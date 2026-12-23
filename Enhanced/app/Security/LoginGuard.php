<?php

namespace App\Security;

use Illuminate\Support\Facades\DB;

/**
 * Counts failed logins per account AND per IP address and locks for longer each time.
 * Emails that do not exist are counted the same way, so a lock does not reveal if an account exists.
 */
class LoginGuard
{
    /** Seconds left before another attempt is allowed (0 = not locked). */
    public static function secondsLocked(string $type, string $value): int
    {
        $until = DB::table('login_locks')->where('lock_key', self::key($type, $value))->value('locked_until');
        return max(0, (int) $until - now()->timestamp);
    }

    /** Record a failure. Returns how many seconds the key is now locked. */
    public static function fail(string $type, string $value): int
    {
        return DB::transaction(function () use ($type, $value) {
            $key = self::key($type, $value);
            $now = now()->timestamp;
            $row = DB::table('login_locks')->where('lock_key', $key)->lockForUpdate()->first();
            $recent = $row && $now - $row->last_failed_at < config('security.login.forget_after');
            $failures = $recent ? $row->failures + 1 : 1;

            $lock = 0;
            foreach (config($type === 'ip' ? 'security.login.ip_steps' : 'security.login.account_steps') as $limit => $seconds) {
                if ($failures >= $limit) {
                    $lock = $seconds;
                }
            }
            DB::table('login_locks')->updateOrInsert(['lock_key' => $key], [
                'failures' => $failures,
                'last_failed_at' => $now,
                'locked_until' => $lock ? $now + $lock : 0,
            ]);
            return $lock;
        });
    }

    public static function clear(string $type, string $value): void
    {
        DB::table('login_locks')->where('lock_key', self::key($type, $value))->delete();
    }

    private static function key(string $type, string $value): string
    {
        return hash_hmac('sha256', $type . '|' . mb_strtolower($value), config('app.key'));
    }
}
