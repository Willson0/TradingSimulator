<?php

namespace App\Http\Controllers;

use App\FastClient;
use App\FastMarket;
use Illuminate\Http\Request;

class FastController extends Controller
{
    public function __construct(private FastClient $client) {}

    public function login(Request $request): array
    {
        return $this->client->login($request->validate(['email' => 'required|string|min:3|max:254', 'password' => 'required|string']));
    }

    public function logout(): array
    {
        return $this->client->logout();
    }

    public function validateToken(): array
    {
        return $this->client->validateToken();
    }

    public function refresh(): array
    {
        return $this->client->refresh();
    }

    public function me(): array
    {
        return $this->client->me();
    }

    public function depth(Request $request, FastMarket $market): array
    {
        abort_unless(session()->has('fast.user'), 401);

        return $market->depth($request);
    }

    public function market(Request $request, FastMarket $market): array
    {
        abort_unless(session()->has('fast.user'), 401);

        return $market->handle($request);
    }

    public function indicators(Request $request, ?string $id = null, ?string $sub = null): array
    {
        abort_unless(session()->has('fast.user'), 401);
        $method = $request->method();
        $path = '/indicators'.($id !== null ? '/'.FastClient::segment($id) : '');
        $body = [];
        if ($sub === 'versions') {
            abort_unless($method === 'GET', 405);
            $path .= '/versions';
        } elseif ($method === 'PUT' || $method === 'POST') {
            abort_if(($method === 'PUT') !== ($id !== null), 405);
            $body = $request->validate(['name' => 'required|string|max:150', 'description' => 'nullable|string|max:2000', 'code' => 'required|string|max:100000', 'parameters' => 'required|array:period', 'parameters.period' => 'integer|min:2|max:100']);
            $body['description'] ??= '';
        } elseif ($method === 'DELETE') {
            abort_if($id === null, 405);
        }

        return $this->client->request($method, $path, $body);
    }

    public function run(Request $request, FastMarket $market): array
    {
        abort_unless(config('fast.runner') && session()->has('fast.user'), 403);
        $data = $request->validate(['indicator_id' => 'required|string', 'version' => 'required|integer|min:1', 'period' => 'required|integer|min:2|max:100']);
        $context = $market->runnerContext();
        $result = $this->client->request('POST', '/internal/run', $context + ['indicator_id' => $data['indicator_id'], 'version' => $data['version'], 'parameters' => ['period' => $data['period']]]);
        abort_unless(isset($result['job_id']), 502);
        session()->put('fast.job', (string) $result['job_id']);

        return $result;
    }

    public function job(string $id): array
    {
        abort_unless(config('fast.runner') && session()->has('fast.user') && session('fast.job') === $id, 403);

        return $this->client->request('GET','/internal/jobs/'.FastClient::segment($id));
    }
}
