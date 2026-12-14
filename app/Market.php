<?php

namespace App;

use Illuminate\Support\Str;

class Market
{
    public const SYMBOLS = [
        'EUR/USD' => ['Евро / Доллар США', 'Форекс', 'FX', 1.0842, 100000],
        'IRUS' => ['Индекс МосБиржи', 'Экономика', 'RUS', 2754, 1],
        'DXY' => ['U.S. Dollar Currency Index', 'Экономика', 'TVC', 104, 1],
        'GER40' => ['Germany 40 CFD', 'Фьючерсы', 'FOREXCOM', 19000, 1],
        'BTC.D' => ['Market Cap BTC Dominance', 'Криптовалюты', 'CRYPTOCAP', 58, 1],
        'SPX' => ['S&P 500', 'Экономика', 'SP', 5700, 1],
        'NAS100' => ['US Tech 100', 'Фьючерсы', 'Capital.com', 20600, 1],
        'GBP/USD' => ['Фунт / Доллар США', 'Форекс', 'FX', 1.26, 100000],
        'BTC/USD' => ['Bitcoin', 'Криптовалюты', 'Crypto', 67432, 1],
        'ETH/USD' => ['Ethereum', 'Криптовалюты', 'Crypto', 3350, 1],
        'AAPL' => ['Apple · US0378331005 · 037833100', 'Акции', 'NASDAQ', 230, 1],
        'MSFT' => ['Microsoft · US5949181045 · 594918104', 'Акции', 'NASDAQ', 420, 1],
        'SPY' => ['SPDR S&P 500 ETF · US78462F1030', 'Фонды', 'NYSE', 570, 1],
        'US10Y' => ['US Treasury 10Y', 'Облигации', 'TVC', 99, 1],
        'XAU/USD' => ['Золото', 'Форекс', 'FX', 2611, 100],
    ];

    private const PATH = [69, 77, 85, 80, 82, 76, 72, 72, 68, 70, 69, 60, 62, 54, 64, 64, 67, 62, 60, 54, 50, 45, 0, 15, 17, 13, 8, 6, 6, 10, 3, 6, 6, 7, 4, 8, 8, 3, 0, 0, 7, 4, 8, 9, 9, 6, 15, 24, 44];

    public function start(string $scenario = 'Базовый', int $capital = 10000): array
    {
        return ['id' => Str::random(12), 'start' => now()->startOfMinute()->timestamp, 'tick' => 0, 'capital' => $capital, 'scenario' => $scenario, 'done' => false, 'trades' => []];
    }

    public function price(string $symbol, float $minute, string $scenario): float
    {
        $seed = array_search($symbol, array_keys(self::SYMBOLS), true);
        $t = $minute + $seed * 83;
        if ($t >= -48 && $t <= 0) {
            $left = (int) floor($t) + 48;
            $curve = self::PATH[$left] - 44 + ($t - floor($t)) * ((self::PATH[$left + 1] ?? 44) - self::PATH[$left]);
        } else {
            $curve = sin($t * .24) * 15 + sin($t * .048) * 28 + sin($t * 8) * 5 + sin($t * .003) * 20;
        }
        if ($minute > 0) {
            $curve += match ($scenario) {
                'Рост' => min(200, $minute * 2),'Падение' => -min(200, $minute * 2),'Волатильность' => sin($minute * 1.7) * 50,default => 0
            };
        }

        return round(self::SYMBOLS[$symbol][3] * (1 + $curve * .00032), 5);
    }

    public function bars(array $state, string $symbol, int $interval): array
    {
        $bars = [];
        for ($i = 359; $i >= 0; $i--) {
            $end = ($state['tick'] - $i * $interval) / 60;
            $open = $this->price($symbol, $end - $interval / 60, $state['scenario']);
            $close = $this->price($symbol, $end, $state['scenario']);
            $high = max($open, $close);
            $low = min($open, $close);
            for ($j = 1; $j < $interval / 60; $j += max(1, intdiv($interval, 3600))) {
                $point = $this->price($symbol, $end - $j, $state['scenario']);
                $high = max($high, $point);
                $low = min($low, $point);
            }
            $bars[] = ['time' => $state['start'] + 60 * $end, 'volume' => 100 + abs(crc32($symbol.$end)) % 10000, 'o' => $open, 'c' => $close, 'h' => round($high + $close * .001 * abs(sin($end * 13)), 5), 'l' => round($low - $close * .001 * abs(cos($end * 7)), 5)];
        }

        return $bars;
    }

    public function daily(array $state, string $symbol): array
    {
        $day = 86400;
        $close = intdiv($state['start'] + $state['tick'], $day) * $day;
        $daily = $this->bars(array_replace($state, ['tick' => $close - $state['start']]), $symbol, $day);

        return $daily;
    }

    public function mark(array $state, array $trade): array
    {
        $mark = $trade['exit'] ?? $this->price($trade['symbol'], ($state['tick'] / 60), $state['scenario']);
        $delta = ($mark - $trade['entry']) * ($trade['side'] === 'Long' ? 1 : -1);

        return $trade + ['mark' => $mark, 'pnl' => round($delta * $trade['size'] * self::SYMBOLS[$trade['symbol']][4], 2), 'roi' => round(100 * $delta / $trade['entry'], 3)];
    }

    public function snapshot(array $state): array
    {
        $balance = $state['capital'];
        $margin = $floating = 0;
        foreach ($state['trades'] as &$trade) {
            $trade = $this->mark($state, $trade);
            if (isset($trade['exit'])) {
                $balance += $trade['pnl'];
            } else {
                $margin += $trade['margin'];
                $floating += $trade['pnl'];
            }
        }

        return $state + ['balance' => round($balance, 2), 'equity' => round($balance + $floating, 2), 'free' => round($balance + $floating - $margin, 2)];
    }

    public function open(array &$state, array $order): void
    {
        $symbol = $order['symbol'];
        $entry = $this->price($symbol, ($state['tick'] / 60), $state['scenario']);
        $margin = round($entry * $order['size'] * self::SYMBOLS[$symbol][4] / 10, 2);
        abort_if($margin <= 0 || $margin > $this->snapshot($state)['free'], 422, 'Недостаточно свободных средств или слишком малый объём');
        foreach (['stop' => -1, 'target' => 1] as $key => $direction) {
            if (isset($order[$key])) {
                abort_if(($order[$key] - $entry) * $direction * ($order['side'] === 'Long' ? 1 : -1) <= 0, 422, 'Проверьте уровни Stop Loss и Take Profit');
            }
        }
        array_unshift($state['trades'], $order + ['id' => Str::random(10), 'entry' => $entry, 'opened' => $state['tick'], 'margin' => $margin]);
    }

    public function close(array &$state, string $id, string $reason): void
    {
        foreach ($state['trades'] as &$trade) {
            if ($trade['id'] === $id && ! isset($trade['exit'])) {
                $trade['exit'] = $this->price($trade['symbol'], ($state['tick'] / 60), $state['scenario']);
                $trade['closed'] = $state['tick'];
                $trade['reason'] = $reason;

                return;
            }
        }
        abort(422, 'Активная позиция не найдена');
    }

    public function advance(array &$state, int $steps): void
    {
        $active = array_filter($state['trades'], fn (array $t) => ! isset($t['exit']));
        while ($steps > 0) {
            $delta = min(60, $steps);
            $steps -= $delta;
            $state['tick'] += $delta;
            if (! $active) {
                $state['tick'] += $steps;
                break;
            }
            foreach ($active as $key => $trade) {
                $price = $this->price($trade['symbol'], ($state['tick'] / 60), $state['scenario']);
                $d = $trade['side'] === 'Long' ? 1 : -1;
                if (isset($trade['stop']) && ($price - $trade['stop']) * $d <= 0) {
                    $this->close($state, $trade['id'], 'Stop Loss');
                    unset($active[$key]);
                } elseif (isset($trade['target']) && ($price - $trade['target']) * $d >= 0) {
                    $this->close($state, $trade['id'], 'Take Profit');
                    unset($active[$key]);
                }
            }
            if ($active && $this->snapshot($state)['equity'] <= 0) {
                $this->finish($state);

                return;
            }
        }
    }

    public function finish(array &$state): void
    {
        foreach ($state['trades'] as $trade) {
            if (! isset($trade['exit'])) {
                $this->close($state, $trade['id'], 'Завершение');
            }
        }
        $state['done'] = true;
    }
}
