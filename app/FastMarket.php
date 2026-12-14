<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class FastMarket
{
    public function __construct(private FastClient $client) {}

    private function owner(): string
    {
        return hash('sha256', config('fast.url').'|'.session('fast.user.id'));
    }

    private function read(): array
    {
        $book = DB::table('fast_books')->where('owner', $this->owner())->value('book');

        return $book ? json_decode($book, true, 512, JSON_THROW_ON_ERROR) : ['version' => 0, 'archive' => [], 'current' => null];
    }

    private function save(array $book): void
    {
        DB::table('fast_books')->updateOrInsert(['owner' => $this->owner()], ['book' => json_encode($book, JSON_THROW_ON_ERROR)]);
    }

    private function catalogue(): array
    {
        $cached = session('fast.catalogue');
        if ($cached && $cached['until'] > time()) {
            return $cached['items'];
        }
        $data = $this->client->request('GET', '/instruments', ['status' => 'active']);
        $items = [];
        foreach ($data['items'] ?? [] as $item) {
            if (! isset($item['id'],$item['symbol'],$item['provider']) || ($item['status'] ?? 'active') !== 'active') {
                continue;
            }
            $key = $item['symbol'];
            if (isset($items[$key])) {
                $key .= ' · '.$item['provider'];
            }
            $items[$key] = $item;
        }
        abort_if(! $items, 404, 'Нет активных инструментов');
        session()->put('fast.catalogue', ['items' => $items, 'until' => time() + 300]);

        return $items;
    }

    private function instrument(array $item): array
    {
        $key = 'fast.instrument'.sha1($item['id']);
        if (! session()->has($key)) {
            session()->put($key, $this->client->request('GET', '/instruments/'.FastClient::segment($item['id'])));
        }

        return array_merge($item, session($key));
    }

    private function intervals(array $item): array
    {
        $result = [];
        foreach ($item['supported_timeframes'] ?? [] as $frame) {
            if (preg_match('/^([1-9]\d*)([smhdw])$/', $frame, $m)) {
                $result[$m[1] * ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400, 'w' => 604800][$m[2]]] = $frame;
            }
        }
        abort_if(! $result, 422, 'Нет поддерживаемых интервалов');

        return $result;
    }

    private function time(string $value): int
    {
        return Carbon::parse($value)->timestamp;
    }

    private function candles(array $item, string $tf, int $end, int $seconds, int $limit = 360): array
    {
        $query = ['provider' => $item['provider'], 'timeframe' => $tf, 'to' => gmdate('Y-m-d\TH:i:s\Z', $end), 'limit' => $limit];
        $base = '/market/'.FastClient::segment($item['symbol']);
        $bars = $this->client->request('GET', $base.'/candles', $query)['candles'] ?? null;
        abort_unless(is_array($bars), 502, 'Не получены свечи');
        $volumes = [];
        if (collect($bars)->contains(fn (array $b) => ! isset($b['volume']))) {
            $query['from'] = gmdate('Y-m-d\TH:i:s\Z', $end - $seconds * $limit);
            unset($query['limit']);
            foreach ($this->client->request('GET', $base.'/volumes', $query)['volumes'] ?? [] as $v) {
                $volumes[$this->time($v['timestamp'])] = $v['volume'];
            }
        }
        $result = [];
        foreach ($bars as $b) {
            $time = $this->time($b['timestamp']);
            if ($time > $end) {
                continue;
            }
            foreach (['open', 'high', 'low', 'close'] as $field) {
                abort_unless(is_numeric($b[$field] ?? null), 502, 'Некорректная свеча');
            }
            $volume = $b['volume'] ?? $volumes[$time] ?? null;
            $result[$time] = ['time' => $time, 'o' => (float) $b['open'], 'h' => (float) $b['high'], 'l' => (float) $b['low'], 'c' => (float) $b['close'], 'volume' => is_numeric($volume) ? (float) $volume : null];
        }
        ksort($result);

        return array_slice(array_values($result), -$limit);
    }

    public function depth(Request $request): array
    {
        $items = $this->catalogue();
        $key = (string) $request->string('symbol');
        abort_unless(isset($items[$key]), 422);
        $item = $this->instrument($items[$key]);
        $state = $this->read()['current'];
        $seconds = $request->integer('interval');
        $tf = $this->intervals($item)[$seconds] ?? null;
        abort_unless($tf, 422);
        $base = '/market/'.FastClient::segment($item['symbol']);
        $end = now()->timestamp;
        $last = null;
        if ($state && ! $state['done']) {
            abort_if($key !== $state['symbol'] || $seconds !== $state['interval'], 422);
            $end = $state['start'] + $state['tick'];
        } else {
            $last = $this->client->request('GET', $base.'/last', ['provider' => $item['provider']]);
        }
        $clusters = $this->client->request('GET', $base.'/clusters', ['provider' => $item['provider'], 'timeframe' => $tf, 'from' => gmdate('Y-m-d\TH:i:s\Z', $end - $seconds * 48), 'to' => gmdate('Y-m-d\TH:i:s\Z', $end)]);
        $levels = array_filter($clusters['clusters'] ?? [], fn (array $c) => $this->time($c['timestamp']) <= $end);

        return ['last' => $last, 'clusters' => array_values($levels)];
    }

    public function runnerContext(): array
    {
        $state = $this->read()['current'];
        abort_unless($state, 422, 'Сначала создайте симуляцию');

        return ['instrument' => $state['raw'], 'timeframe' => $state['tf'], 'from' => gmdate('Y-m-d\TH:i:s\Z', $state['start']), 'to' => gmdate('Y-m-d\TH:i:s\Z', $state['start'] + $state['tick'])];
    }

    public function handle(Request $request): array
    {
        $lock = Cache::lock('fast:'.$this->owner(), 90);
        abort_unless($lock->get(), 409, 'Состояние уже обновляется');
        try {
            return $this->process($request);
        } finally {
            $lock->release();
        }
    }

    private function process(Request $r): array
    {
        $book = $this->read();
        $state = &$book['current'];
        $action = $r->isMethod('get') ? 'view' : $r->validate(['action' => 'required|in:open,close,step,play,pause,finish,restart'])['action'];
        if ($action !== 'view') {
            abort_if($r->integer('version', -1) !== $book['version'], 409, 'Состояние изменилось');
        }
        $items = $this->catalogue();
        $locked = $state && ! $state['done'];
        $key = $r->boolean('resume') && $state ? $state['symbol'] : (string) $r->string('symbol');
        if (! isset($items[$key]) && $action === 'view' && $r->boolean('resume')) {
            $key = array_key_first($items);
        }
        abort_unless(isset($items[$key]), 422, 'Инструмент недоступен');
        $item = $this->instrument($items[$key]);
        $frames = $this->intervals($item);
        $seconds = $r->boolean('resume') && $state ? $state['interval'] : $r->integer('interval');
        if (! isset($frames[$seconds]) && $action === 'view') {
            $seconds = array_key_first($frames);
        }
        abort_unless(isset($frames[$seconds]), 422, 'Интервал недоступен');
        $tf = $frames[$seconds];
        if ($locked && ($key !== $state['symbol'] || $seconds !== $state['interval'])) {
            abort(422, 'Для смены инструмента или периода завершите симуляцию');
        }
        if ($action === 'restart') {
            abort_if($locked, 409, 'Завершите симуляцию');
            $r->validate(['start_at' => 'required|date|before_or_equal:now', 'capital' => 'required|integer|min:100|max:10000000']);
            $new = $this->client->request('POST', '/simulations', ['instrument_id' => $item['id'], 'timeframe' => $tf, 'start_at' => gmdate('Y-m-d\TH:i:s\Z', $this->time($r->start_at))]);
            abort_unless(isset($new['id'],$new['start_at'],$new['current_timestamp']), 502, 'Не получено состояние симуляции');
            if ($state) {
                array_unshift($book['archive'], $state);
            }
            $state = ['id' => (string) $new['id'], 'symbol' => $key, 'raw' => $item['symbol'], 'interval' => $seconds, 'tf' => $tf, 'scenario' => 'История · '.$key, 'start' => $this->time($new['start_at']), 'tick' => 0, 'capital' => $r->integer('capital'), 'trades' => [], 'done' => false, 'playing' => false];
            $this->syncClock($state, $new);
            $book['version']++;
            $this->save($book);
        } elseif ($action !== 'view') {
            abort_unless($locked, 422, 'Сначала создайте симуляцию');
            $base = '/simulations/'.FastClient::segment($state['id']);
            if ($action === 'open') {
                $order = $r->validate(['side' => 'required|in:Long,Short', 'size' => 'required|numeric|min:0.00000001', 'stop' => 'prohibited', 'target' => 'prohibited']);
                $p = $this->client->request('POST', '/positions', ['simulation_id' => $state['id'], 'side' => strtolower($order['side']), 'size' => (float) $order['size']]);
                $this->mergePosition($state, $p);
            } elseif ($action === 'close') {
                $this->close($state, (string) $r->string('id'));
            } elseif ($action === 'finish') {
                if ($state['playing']) {
                    $this->syncClock($state, $this->client->request('POST', $base.'/pause'));
                    $this->save($book);
                }
                $this->syncPositions($state);
                foreach ($state['trades'] as $t) {
                    if (! isset($t['exit'])) {
                        $this->close($state, $t['id']);
                        $this->save($book);
                    }
                }
                $this->client->request('POST', $base.'/stop');
                $state['done'] = true;
                $state['playing'] = false;
            } else {
                if ($action === 'play') {
                    $r->validate(['speed' => 'required|numeric|in:0.5,1,2,4']);
                }
                $data = match ($action) {
                    'step' => ['steps' => 1],'play' => ['speed' => (float) $r->speed],default => []
                };
                $response = $this->client->request('POST', $base.'/'.($action === 'step' ? 'next' : $action), $data);
                $this->syncClock($state, $response);
                if ($action === 'play') {
                    $state['speed'] = (float) $r->speed;
                }
            }
            $book['version']++;
            $this->save($book);
        }
        if ($state && ! $state['done']) {
            if ($action === 'view') {
                $remote = $this->client->request('GET', '/simulations/'.FastClient::segment($state['id']));
                $this->syncClock($state, $remote);
            }
            $this->syncPositions($state);
        }
        $view = $state ?? ['id' => 'preview', 'symbol' => $key, 'capital' => 10000, 'scenario' => 'Предпросмотр', 'start' => now()->timestamp, 'tick' => 0, 'trades' => [], 'playing' => false, 'done' => false];
        $realized = $floating = 0;
        foreach ($view['trades'] as $trade) {
            if (isset($trade['exit'])) {
                $realized += $trade['pnl'];
            } else {
                $floating += $trade['pnl'];
            }
        }
        $view['balance'] = $view['capital'] + $realized;
        $view['equity'] = $view['balance'] + $floating;
        if ($state) {
            $state = $view;
            $this->save($book);
        }
        $end = $state && $key === $state['symbol'] ? $view['start'] + $view['tick'] : now()->timestamp;
        $bars = $this->candles($item, $tf, $end, $seconds);
        if ($bars && $r->boolean('profile')) {
            $levels = $this->client->request('GET', '/market/'.FastClient::segment($item['symbol']).'/clusters', [
                'provider' => $item['provider'],
                'timeframe' => $tf,
                'from' => gmdate('Y-m-d\TH:i:s\Z', $bars[0]['time']),
                'to' => gmdate('Y-m-d\TH:i:s\Z', $end),
            ]);
            $byTime = [];
            foreach ($levels['clusters'] ?? [] as $level) {
                $time = $this->time($level['timestamp']);
                if ($time <= $end) {
                    $byTime[$time][] = [(float) $level['price'], (float) $level['buy_volume'] + (float) $level['sell_volume']];
                }
            }
            foreach ($bars as $index => $bar) {
                $bars[$index]['levels'] = $byTime[$bar['time']] ?? [];
            }
        }
        $daily = [];
        if ($r->input('indicator') === 'ADR' && isset($frames[86400])) {
            $daily = $this->candles($item, $frames[86400], $end - 86400, 86400);
            foreach ($daily as &$d) {
                $d['time'] += 86400;
            }
        }
        $symbols = [];
        foreach ($items as $name => $v) {
            $symbols[$name] = [$v['name'] ?? $v['symbol'], $v['category'] ?? '', $v['provider'], $v['precision'] ?? 5, 1];
        }

        return ['user' => session('fast.user'), 'version' => $book['version'], 'people' => [], 'current' => $view, 'archive' => $book['archive'], 'bars' => $bars, 'daily' => $daily, 'symbols' => $symbols, 'symbol' => $key, 'interval' => $seconds, 'frames' => array_keys($frames), 'runner' => config('fast.runner'), 'remote' => true, 'precision' => $item['precision'] ?? 5, 'preview' => ! $state];
    }

    private function syncClock(array &$state, array $response): void
    {
        if (isset($response['current_timestamp'])) {
            $state['tick'] = max(0, $this->time($response['current_timestamp']) - $state['start']);
        }
        $state['playing'] = ($response['status'] ?? 'paused') === 'running';
        $state['done'] = in_array($response['status'] ?? '', ['stopped', 'finished', 'completed'], true);
        $state['speed'] = $response['speed'] ?? $state['speed'] ?? 1;
    }

    private function syncPositions(array &$state): void
    {
        $data = $this->client->request('GET', '/simulations/'.FastClient::segment($state['id']).'/positions');
        abort_unless(is_array($data['positions'] ?? null), 502, 'Не получены позиции');
        foreach ($data['positions'] as $position) {
            $this->mergePosition($state, $position);
        }
    }

    private function close(array &$state, string $id): void
    {
        $t = collect($state['trades'])->firstWhere('id', '===', $id);
        abort_if(! $t || isset($t['exit']), 422, 'Активная позиция не найдена');
        $data = $this->client->request('POST', '/positions/'.FastClient::segment($id).'/close');
        $this->mergePosition($state, $data);
    }

    private function mergePosition(array &$state, array $p): void
    {
        abort_unless(isset($p['id'],$p['status']), 502, 'Не получена позиция');
        $id = (string) $p['id'];
        $index = array_search($id, array_column($state['trades'], 'id'), true);
        $old = $index === false ? [] : $state['trades'][$index];
        if (isset($old['exit'])) {
            return;
        }
        $entry = (float) ($p['entry_price'] ?? $old['entry'] ?? 0);
        $size = (float) ($p['size'] ?? $old['size'] ?? 0);
        $mark = (float) ($p['exit_price'] ?? $p['current_price'] ?? $entry);
        $pnl = (float) ($p['realized_pnl'] ?? $p['pnl'] ?? 0);
        $t = ['id' => $id, 'symbol' => $state['symbol'], 'side' => ucfirst($p['side'] ?? $old['side'] ?? ''), 'size' => $size, 'entry' => $entry, 'mark' => $mark, 'pnl' => $pnl, 'roi' => $entry * $size ? 100 * $pnl / ($entry * $size) : 0, 'opened' => isset($p['opened_at']) ? $this->time($p['opened_at']) - $state['start'] : ($old['opened'] ?? $state['tick'])];
        if ($p['status'] === 'closed') {
            $t += ['exit' => $mark, 'closed' => isset($p['closed_at']) ? $this->time($p['closed_at']) - $state['start'] : $state['tick'], 'reason' => 'Закрыта'];
        }
        if ($index === false) {
            array_unshift($state['trades'], $t);
        } else {
            $state['trades'][$index] = $t;
        }
    }
}
