<?php

namespace Tests\Feature;

use App\Market;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SimulatorTest extends TestCase
{
    use RefreshDatabase;

    private function action(string $action, int $version, array $data = []): TestResponse
    {
        return $this->postJson('/api/market', $data + ['action' => $action, 'version' => $version, 'symbol' => 'EUR/USD', 'interval' => 60]);
    }

    private function start(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_only_opted_in_names_are_visible_to_other_accounts(): void
    {
        $listed = User::factory()->create(['name' => 'Public', 'listed' => true]);
        User::factory()->create(['name' => 'Private']);
        $this->start();
        $this->getJson('/api/market?symbol=AAPL&interval=60')->assertJsonPath('people', ['Public'])->assertJsonMissing(['email' => $listed->email]);
    }

    public function test_replay_scenarios_change_prices_and_do_not_mix_accounts(): void
    {
        $prices = [];
        foreach (['Рост', 'Падение', 'Базовый', 'Волатильность'] as $name) {
            $this->start();
            $this->action('restart', 0, ['scenario' => $name, 'capital' => 5000])->assertOk();
            $prices[$name] = $this->action('step', 1, ['interval' => 900])->assertOk()->json('bars.359.c');
        }
        $this->assertGreaterThan($prices['Базовый'], $prices['Рост']);
        $this->assertLessThan($prices['Базовый'], $prices['Падение']);
        $this->assertNotEquals($prices['Базовый'], $prices['Волатильность']);
    }

    public function test_private_market_requires_a_session(): void
    {
        $this->getJson('/api/market')->assertUnauthorized();
        $this->action('finish', 0)->assertUnauthorized();
    }

    public function test_registration_and_profile_updates_are_not_exposed(): void
    {
        $this->postJson('/api/register', ['name' => 'Test', 'email' => 'test@example.org', 'password' => 'demo-pass'])->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.org']);
        $this->start();
        $this->postJson('/api/profile', ['name' => 'Changed'])->assertNotFound();
    }

    public function test_phone_login_and_logout(): void
    {
        User::factory()->create(['name' => 'Testing', 'email' => 'test@example.org', 'phone' => '+71234567890', 'password' => 'demo-pass']);
        $this->postJson('/api/login', ['login' => 'test@example.org', 'password' => 'demo-pass'])->assertOk();
        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest();
        $this->postJson('/api/login', ['login' => 'test@example.org', 'password' => 'invalid'])->assertUnprocessable();
        $this->postJson('/api/login', ['login' => '+71234567890', 'password' => 'demo-pass'])->assertOk();
        $this->getJson('/api/market?symbol=SPX&interval=60')->assertJsonPath('user.name', 'Testing')->assertJsonMissingPath('user.password');
    }

    public function test_reset_link_works_only_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->postJson('/api/forgot', ['email' => $user->email])->assertOk();
        $notification = Notification::sent($user, ResetPassword::class)->first();
        $this->assertNotNull($notification);
        $data = ['email' => $user->email, 'token' => $notification->token, 'password' => 'new-demo-pass'];
        $this->postJson('/api/reset', $data)->assertOk();
        $this->postJson('/api/reset', $data)->assertUnprocessable();
        $this->postJson('/api/login', ['login' => $user->email, 'password' => $data['password']])->assertOk();
    }

    public function test_oauth_checks_state_and_uses_provider_id(): void
    {
        config(['services.yandex.id' => 'id', 'services.yandex.secret' => 'test']);
        Http::fake(['oauth.yandex.ru/token' => Http::response(['access_token' => 'abc']), 'login.yandex.ru/info*' => Http::response(['id' => '42', 'default_email' => 'user@example.org'])]);
        $this->get('/yandex?code=foo&state=fake')->assertForbidden();
        $this->get('/yandex')->assertRedirect();
        $this->get('/yandex?code=test&state='.session('oauth'))->assertRedirect('/');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['yandex_id' => '42']);
    }

    public function test_market_prices_and_accounting_are_server_controlled(): void
    {
        $this->start();
        $first = $this->getJson('/api/market?symbol=EUR%2FUSD&interval=60')->assertOk()->assertJsonCount(360, 'bars')->json();
        $open = $this->action('open', 0, ['side' => 'Long', 'size' => 0.1, 'entry' => 1, 'pnl' => 100000])->assertOk()->json('current.trades.0');
        $this->assertEquals($first['bars'][359]['c'], $open['entry']);
        $this->assertEquals(0, $open['pnl']);
        $this->action('step', 0)->assertConflict();
        $step = $this->action('step', 1)->assertOk()->json();
        $expected = round(($step['bars'][359]['c'] - $open['entry']) * 10000, 2);
        $this->assertGreaterThan(0, $expected);
        $this->assertEquals($expected, $step['current']['trades'][0]['pnl']);
        $close = $this->action('close', 2, ['id' => $open['id'], 'symbol' => 'AAPL'])->assertOk()->json('current');
        $this->assertEquals(10000 + $expected, $close['balance']);
        $this->assertEquals($close['balance'], $close['free']);
        $this->action('close', 3, ['id' => $open['id']])->assertUnprocessable();
        $this->action('finish', 3)->assertJsonPath('current.done', true);
        $this->action('step', 4)->assertUnprocessable();
        $this->action('restart', 4, ['capital' => 5000, 'scenario' => 'Рост'])->assertOk()->assertJsonCount(1, 'archive.0.trades')->assertJsonCount(0, 'current.trades')->assertJsonPath('current.capital', 5000);
    }

    public function test_orders_are_isolated_and_invalid_orders_are_rejected(): void
    {
        $this->start();
        foreach ([['size' => -1], ['size' => 100], ['size' => .001], ['stop' => 2], ['target' => 1], ['side' => 'bad'], ['symbol' => 'bad'], ['interval' => 0]] as $invalid) {
            $this->action('open', 0, $invalid + ['side' => 'Long', 'size' => 0.1])->assertUnprocessable();
        }
        $id = $this->action('open', 0, ['side' => 'Short', 'size' => 0.1])->assertOk()->json('current.trades.0.id');
        $this->action('restart', 1, ['scenario' => 'Рост', 'capital' => 1000])->assertUnprocessable();
        $this->start();
        $this->action('close', 0, ['id' => $id])->assertUnprocessable();
        $this->action('step', 0)->assertJsonCount(0, 'current.trades');
    }

    public function test_stops_and_targets_trigger_inside_a_longer_interval(): void
    {
        $this->start();
        $this->action('open', 0, ['side' => 'Short', 'size' => .1, 'stop' => 1.085])->assertOk();
        $this->action('open', 1, ['side' => 'Long', 'size' => .1, 'target' => 1.085])->assertOk();
        $state = $this->action('step', 2, ['interval' => 3600])->assertOk()->json('current');
        $this->assertEquals('Take Profit', $state['trades'][0]['reason']);
        $this->assertEquals('Stop Loss', $state['trades'][1]['reason']);
        $this->assertEquals(60, $state['trades'][0]['closed']);
        $this->assertEquals(10000, $state['balance']);
    }

    public function test_all_symbols_have_consistent_ohlc_and_settle_on_finish(): void
    {
        $this->start();
        foreach (array_keys(Market::SYMBOLS) as $symbol) {
            $bars = $this->getJson('/api/market?'.http_build_query(['symbol' => $symbol, 'interval' => 15]))->assertOk()->json('bars');
            foreach ($bars as $i => $bar) {
                $this->assertGreaterThanOrEqual(max($bar['o'], $bar['c']), $bar['h']);
                $this->assertLessThanOrEqual(min($bar['o'], $bar['c']), $bar['l']);
                if ($i) {
                    $this->assertEquals($bars[$i - 1]['c'], $bar['o']);
                }
            }
        }
        $this->action('open', 0, ['side' => 'Short', 'size' => .1])->assertOk();
        $this->action('step', 1, ['interval' => 15])->assertJsonPath('current.tick', 15);
        $this->action('finish', 2)->assertJsonPath('current.trades.0.closed', 15)->assertJsonPath('current.done', true);
    }
}
