<?php

namespace App;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class FastClient
{
    public static function segment(string $id): string
    {
        abort_unless($id !== '' && ! in_array($id, ['.', '..'], true), 422, 'Некорректный идентификатор');

        return rawurlencode($id);
    }

    private function send(string $method, string $path, array $data = [], ?string $token = null): Response
    {
        $client = Http::baseUrl(config('fast.url'))->connectTimeout(2)->timeout(7)->acceptJson()->withoutRedirecting();
        if ($token !== null) {
            $client->withToken($token);
        }
        try {
            return $client->send($method, $path, $data ? [$method === 'GET' ? 'query' : 'json' => $data] : []);
        } catch (ConnectionException) {
            abort(503, 'Нет связи с сервисом. Проверьте состояние перед повтором действия.');
        }
    }

    public function logout(): array
    {
        session()->invalidate();
        session()->regenerateToken();

        return ['ok' => true];
    }

    private function decode(Response $r, bool $login = false): array
    {
        if (in_array($r->status(), [401, 403])) {
            if (! $login) {
                session()->forget(['fast.tokens', 'fast.user']);
            }
            abort($r->status(), $r->status() === 403 ? 'Нет активной подписки' : ($login ? 'Неверный пароль' : 'Сессия истекла. Войдите снова.'));
        }
        if ($r->status() === 204) {
            return [];
        }
        if (! $r->successful()) {
            abort(match ($r->status()) {
                404,409,422,429 => $r->status(),default => 502
            }, match ($r->status()) {
                404 => 'Данные не найдены',409 => 'Состояние изменилось',422 => 'Сервис отклонил параметры запроса',429 => 'Слишком много запросов',default => 'Сервис вернул ошибку'
            });
        }
        abort_unless(is_array($r->json()), 502, 'Ответ сервиса не соответствует контракту');

        return $r->json();
    }

    private function pair(array $tokens): void
    {
        foreach (['access_token', 'refresh_token'] as $name) {
            if (! is_string($tokens[$name] ?? null) || $tokens[$name] === '') {
                session()->forget(['fast.tokens', 'fast.user']);
                abort(502, 'Сервис не вернул пару токенов');
            }
        }
        session()->put('fast.tokens', Crypt::encrypt([$tokens['access_token'], $tokens['refresh_token']]));
    }

    public function login(array $credentials): array
    {
        abort_if(session()->has('fast.user'), 409);
        $this->pair($this->decode($this->send('POST', '/auth/login', $credentials), true));
        $profile = $this->me();
        session()->regenerate();

        return $profile;
    }

    public function me(): array
    {
        $user = $this->request('GET', '/auth/me');
        abort_unless(isset($user['id'],$user['email']), 502, 'Не получены данные профиля');
        if (session()->has('fast.user') && (string) session('fast.user.id') !== (string) $user['id']) {
            session()->forget(['fast.tokens', 'fast.user']);
            abort(401, 'Пользователь изменился');
        }
        $profile = ['id' => (string) $user['id'], 'email' => $user['email'], 'name' => $user['username'] ?? $user['email'], 'status' => $user['status'] ?? null];
        session()->put('fast.user', $profile);

        return $profile;
    }

    public function validateToken(): array
    {
        abort_unless(session()->has('fast.user') && session()->has('fast.tokens'), 401);
        [$token] = Crypt::decrypt(session('fast.tokens'));
        $result = $this->decode($this->send('POST', '/auth/validate', ['token' => $token], $token));
        if (! ($result['valid'] ?? false) || (string) ($result['user_id'] ?? '') !== (string) session('fast.user.id')) {
            session()->forget(['fast.tokens', 'fast.user']);
            abort(401, 'Сессия истекла');
        }

        return ['valid' => true, 'expires_at' => $result['expires_at'] ?? null];
    }

    public function refresh(): array
    {
        abort_unless(session()->has('fast.tokens'), 401);
        [, $refresh] = Crypt::decrypt(session('fast.tokens'));
        $this->pair($this->decode($this->send('POST', '/auth/refresh', ['refresh_token' => $refresh])));

        return ['ok' => true];
    }

    public function request(string $method, string $path, array $data = []): array
    {
        abort_unless(session()->has('fast.tokens'), 401, 'Войдите в аккаунт');
        [$token] = Crypt::decrypt(session('fast.tokens'));
        $r = $this->send($method, $path, $data, $token);
        if ($r->status() === 401) {
            $this->refresh();
            [$token] = Crypt::decrypt(session('fast.tokens'));
            $r = $this->send($method,$path,$data,$token);
        }

        return $this->decode($r);
    }
}
