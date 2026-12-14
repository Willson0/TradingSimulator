<?php

namespace App\Http\Controllers;

use App\Market;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SimulatorController extends Controller
{
    public function __construct(private Market $market) {}

    public function index(Request $request): array
    {
        return $this->process($request, 'view');
    }

    public function update(Request $request): array
    {
        $request->validate(['action' => 'required|in:open,close,step,finish,restart', 'version' => 'required|integer']);

        return $this->process($request, $request->input('action'));
    }

    private function process(Request $request, string $action): array
    {
        $request->validate(['symbol' => ['required', Rule::in(array_keys(Market::SYMBOLS))], 'interval' => 'required|integer|min:1|max:604800']);

        return DB::transaction(function () use ($request, $action): array {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $book = json_decode($user->simulation ?? 'null', true) ?? ['current' => $this->market->start(), 'archive' => [], 'version' => 0];
            $state = &$book['current'];
            if ($action !== 'view') {
                abort_if($book['version'] !== $request->integer('version'), 409, 'Данные изменились. Повторите действие.');
                abort_if($state['done'] && $action !== 'restart', 422, 'Симуляция завершена');
                switch ($action) {
                    case 'open':
                        $this->market->open($state, $request->validate(['symbol' => 'required|string', 'side' => 'required|in:Long,Short', 'size' => 'required|numeric|min:0.01|max:10000|decimal:0,2', 'stop' => 'nullable|numeric|min:0.00001|max:10000000', 'target' => 'nullable|numeric|min:0.00001|max:10000000']));
                        break;
                    case 'close':
                        $this->market->close($state, (string) $request->string('id'), 'Вручную');
                        break;
                    case 'step':
                        $this->market->advance($state, $request->integer('interval'));
                        break;
                    case 'finish':
                        $this->market->finish($state);
                        break;
                    case 'restart':
                        $request->validate(['scenario' => 'required|in:Базовый,Рост,Падение,Волатильность', 'capital' => 'required|integer|min:100|max:10000000']);
                        abort_if(! $state['done'] && count($state['trades']), 422, 'Сначала завершите текущую симуляцию');
                        if (count($state['trades'])) {
                            array_unshift($book['archive'], $state);
                        }
                        $state = $this->market->start($request->scenario, $request->integer('capital'));
                }
                $book['version']++;
            }
            if (! $user->simulation || $action !== 'view') {
                $user->simulation = json_encode($book, JSON_THROW_ON_ERROR);
                $user->save();
            }
            $people = User::where('listed', true)->where('id', '!=', $user->id)->orderBy('name')->limit(100)->pluck('name');

            return ['user' => $user->only('id', 'name', 'email'), 'people' => $people, 'version' => $book['version'], 'symbols' => Market::SYMBOLS, 'current' => $this->market->snapshot($state), 'archive' => array_map($this->market->snapshot(...), $book['archive']), 'daily' => $this->market->daily($state, $request->symbol), 'bars' => $this->market->bars($state, $request->symbol, $request->integer('interval'))];
        }, 3);
    }
}
