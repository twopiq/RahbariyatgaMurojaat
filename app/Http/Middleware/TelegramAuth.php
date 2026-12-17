<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Telegram Mini App initData tekshiruvi (HMAC-SHA256, bot tokeni bilan) — har bir /api so'rovida. */
class TelegramAuth
{
    public static function check(string $init, string $token, int $maxAge = 172800): ?array
    {
        if ($init === '' || $token === '') {
            return null;
        }
        parse_str($init, $pairs);
        $got = $pairs['hash'] ?? null;
        unset($pairs['hash']);
        if (! is_string($got) || ! isset($pairs['user'])) {
            return null;
        }
        ksort($pairs);
        $check = implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($pairs), $pairs));
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        if (! hash_equals(hash_hmac('sha256', $check, $secret), $got)) {
            return null;
        }
        if (time() - (int) ($pairs['auth_date'] ?? 0) > $maxAge) {
            return null;
        }
        $u = json_decode($pairs['user'], true);
        return is_array($u) && isset($u['id']) ? $u : null;
    }

    public function handle(Request $request, Closure $next)
    {
        $user = self::check((string) ($request->header('X-Init-Data') ?: $request->query('init', '')), (string) config('murojaat.bot_token'));
        if (! $user) {
            return response()->json(['error' => 'auth'], 401);
        }
        $request->attributes->set('uid', (int) $user['id']);
        $request->attributes->set('tg_user', $user);
        return $next($request);
    }
}
