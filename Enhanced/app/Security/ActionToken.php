<?php

namespace App\Security;

use Illuminate\Support\Facades\Auth;

/**
 * Second CSRF token for dangerous actions (delete, change password, change role).
 * Laravel's own token is the same for the whole session. This one only works for one user, one session,
 * one action and one record, it expires, and it can only be used once.
 */
class ActionToken
{
    public static function make(string $action, string|int $subject): string
    {
        $expires = now()->timestamp + config('security.action_token_seconds');
        $nonce = bin2hex(random_bytes(8));
        return "$expires.$nonce." . self::sign($action, $subject, $expires, $nonce);
    }

    public static function consume(?string $token, string $action, string|int $subject): bool
    {
        if (!preg_match('/^(\d{10})\.([a-f0-9]{16})\.([a-f0-9]{64})$/', (string) $token, $m)) {
            return false;
        }
        [, $expires, $nonce, $signature] = $m;
        $now = now()->timestamp;
        $used = array_filter(session('used_action_tokens', []), fn ($until) => $until >= $now);

        if ($expires < $now || isset($used[$nonce]) || !hash_equals(self::sign($action, $subject, $expires, $nonce), $signature)) {
            return false;
        }
        $used[$nonce] = (int) $expires;
        session(['used_action_tokens' => $used]);
        return true;
    }

    private static function sign(string $action, string|int $subject, string|int $expires, string $nonce): string
    {
        return hash_hmac('sha256', implode('|', [session()->getId(), Auth::id(), $action, $subject, $expires, $nonce]), config('app.key'));
    }
}
