<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function login(Request $request): array
    {
        $data = $request->validate(['login' => 'required|string|max:254', 'password' => 'required|string|max:72']);
        $field = str_contains($data['login'], '@') ? 'email' : 'phone';
        if (! Auth::attempt([$field => $data['login'], 'password' => $data['password']])) {
            throw ValidationException::withMessages(['login' => 'Неверный логин или пароль']);
        }
        $request->session()->regenerate();

        return ['ok' => true];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }

    public function forgot(Request $request): array
    {
        Password::sendResetLink($request->validate(['email' => 'required|email']));

        return ['ok' => true];
    }

    public function reset(Request $request): array
    {
        $data = $request->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => 'required|string|min:8|max:72']);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
        });
        abort_unless($status === Password::PASSWORD_RESET, 422, 'Ссылка недействительна или устарела');

        return ['ok' => true];
    }

    public function yandex(Request $request): RedirectResponse
    {
        $id = config('services.yandex.id');
        $secret = config('services.yandex.secret');
        if (! $id || ! $secret) {
            return redirect('/?error=config');
        }
        if ($request->has('error')) {
            return redirect('/?error=oauth');
        }
        if (! $request->has('code')) {
            $request->session()->put('oauth', $state = Str::random(48));

            return redirect()->away('https://oauth.yandex.ru/authorize?'.http_build_query(['client_id' => $id, 'response_type' => 'code', 'state' => $state, 'redirect_uri' => route('yandex')]));
        }
        $state = $request->session()->pull('oauth');
        abort_unless($state && hash_equals($state, (string) $request->string('state')), 403);
        $token = Http::asForm()->timeout(10)->post('https://oauth.yandex.ru/token', ['grant_type' => 'authorization_code', 'code' => (string) $request->string('code'), 'client_id' => $id, 'client_secret' => $secret])->json('access_token');
        if (! $token) {
            return redirect('/?error=oauth');
        }
        $info = Http::withToken($token, 'OAuth')->timeout(10)->get('https://login.yandex.ru/info', ['format' => 'json'])->json();
        if (empty($info['id']) || empty($info['default_email'])) {
            return redirect('/?error=oauth');
        }
        $user = User::firstWhere('yandex_id', $info['id']);
        if (! $user) {
            if (User::whereEmail($info['default_email'])->exists()) {
                return redirect('/?error=existing');
            }
            $user = new User(['email' => $info['default_email'], 'name' => $info['display_name'] ?? 'Яндекс', 'password' => Str::random(48)]);
            $user->yandex_id = $info['id'];
            $user->save();
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/');
    }
}
