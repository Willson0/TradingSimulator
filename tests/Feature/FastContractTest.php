<?php

namespace Tests\Feature;

use App\FastClient;
use App\FastMarket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FastContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fast.url' => 'http://mock.test']);
        Http::preventStrayRequests();
    }

    public function test_tokens_are_rotated_in_pairs_and_retry_uses_the_new_bearer(): void
    {
        Http::fake([
            'mock.test/auth/login' => Http::response(['access_token' => 'a1', 'refresh_token' => 'r1', 'token_type' => 'bearer']),
            'mock.test/auth/refresh' => Http::sequence()->push(['access_token' => 'a2', 'refresh_token' => 'r2'])->push(['access_token' => 'a3', 'refresh_token' => 'r3']),
            'mock.test/auth/me' => Http::sequence()->push([], 401)->push(['id' => 'u', 'username' => 'Имя', 'email' => 'u@test.org'])->push([], 401)->push(['id' => 'u', 'email' => 'u@test.org']),
        ]);
        $client = app(FastClient::class);
        $profile = $client->login(['email' => 'u@test.org', 'password' => 'password']);
        $this->assertSame('Имя', $profile['name']);
        $this->assertArrayNotHasKey('access_token', $profile);
        $client->me();
        Http::assertSent(fn ($r) => $r->url() === 'http://mock.test/auth/refresh' && $r->data() === ['refresh_token' => 'r2']);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer a3'));
        Http::assertSentCount(7);
        $client->logout();
        $this->assertFalse(session()->has('fast.tokens'));
    }

    public function test_validate_checks_identity_and_hides_bearer(): void
    {
        Http::fake([
            'mock.test/auth/login' => Http::response(['access_token' => 'a', 'refresh_token' => 'r']),
            'mock.test/auth/me' => Http::response(['id' => 'u', 'email' => 'u@test.org']),
            'mock.test/auth/validate' => Http::sequence()->push(['valid' => true, 'user_id' => 'u'])->push(['valid' => true, 'user_id' => 'other']),
        ]);
        $client = app(FastClient::class);
        $client->login(['email' => 'u@test.org', 'password' => 'password']);
        $this->assertSame(['valid' => true, 'expires_at' => null], $client->validateToken());
        Http::assertSent(fn ($r) => $r->url() === 'http://mock.test/auth/validate' && $r->data() === ['token' => 'a']);
        try {
            $client->validateToken();
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
        $this->assertFalse(session()->has('fast.tokens'));
    }

    public function test_subscription_failure_is_not_retried(): void
    {
        Http::fake(['mock.test/auth/login' => Http::response([], 403)]);
        try {
            app(FastClient::class)->login(['email' => 'usr', 'password' => '123']);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Http::assertSentCount(1);
        $this->assertFalse(session()->has('fast.user'));
    }

    public function test_invalid_refresh_clears_session_and_never_replays_an_order(): void
    {
        Http::fake(['mock.test/auth/login' => Http::response(['access_token' => 'a', 'refresh_token' => 'b']), 'mock.test/auth/me' => Http::response(['id' => '1', 'email' => 'me@example.org']), '*' => Http::response([], 401)]);
        $client = app(FastClient::class);
        $client->login(['email' => 'me@example.org', 'password' => 'password']);
        try {
            $client->request('POST', '/positions', ['size' => 1]);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
        Http::assertSentCount(4);
        $this->assertFalse(session()->has('fast.tokens'));
    }

    public function test_market_uses_provider_supports_short_history_and_discards_future_bars(): void
    {
        $item = ['id' => 'eurusd', 'symbol' => 'EURUSD', 'provider' => 'oanda', 'precision' => 5];
        $candle = ['open' => 1.12, 'high' => 1.13, 'low' => 1.11, 'close' => 1.121, 'volume' => 12];
        Http::fake([
            'mock.test/auth/login' => Http::response(['access_token' => 'a', 'refresh_token' => 'b']),
            'mock.test/auth/me' => Http::response(['id' => '1', 'email' => 'me@example.org']),
            'mock.test/instruments?*' => Http::response(['items' => [$item]]),
            'mock.test/instruments/eurusd' => Http::response($item + ['supported_timeframes' => ['1m', '1h']]),
            'mock.test/market/EURUSD/candles*' => Http::response(['candles' => [$candle + ['timestamp' => '2100-01-02T00:00:00Z'], $candle + ['timestamp' => '2020-01-01T00:00:00Z']]]),
        ]);
        app(FastClient::class)->login(['email' => 'me@example.org', 'password' => 'password']);
        $result = app(FastMarket::class)->handle(Request::create('/api/market', 'GET', ['resume' => 1, 'symbol' => 'EUR/USD', 'interval' => 60]));
        $this->assertCount(1, $result['bars']);
        $this->assertSame([60, 3600], $result['frames']);
        $this->assertSame(1.121, $result['bars'][0]['c']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'provider=oanda') && str_contains($r->url(), 'timeframe=1m'));
    }
}
