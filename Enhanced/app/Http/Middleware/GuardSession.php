<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Checks on every request that a logged in session may still be used. */
class GuardSession
{
    /** Called once at login (see AppServiceProvider). */
    public static function start(User $user): void
    {
        session(['guard' => [
            'started' => now()->timestamp,
            'last' => now()->timestamp,
            'browser' => self::browser(),
            'version' => $user->session_version,
        ]]);
    }

    public function handle(Request $request, Closure $next)
    {
        if ($user = Auth::user()) {
            if ($reason = $this->problem($user, session('guard'))) {
                AuditLog::record('session.ended', ['reason' => $reason]);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->with('notice', 'Your session has ended. Please log in again.');
            }
            session(['guard.last' => now()->timestamp]);
        }
        return $next($request);
    }

    private function problem(User $user, ?array $guard): ?string
    {
        $now = now()->timestamp;
        return match (true) {
            !$guard => 'unknown session',
            $user->suspended_at !== null => 'account suspended',
            (int) $guard['version'] !== (int) $user->session_version => 'password, role or two-factor changed',
            !hash_equals($guard['browser'], self::browser()) => 'different browser',
            $now - $guard['last'] > config('security.session.idle_seconds') => 'idle too long',
            $now - $guard['started'] > config('security.session.absolute_seconds') => 'maximum time reached',
            default => null,
        };
    }

    private static function browser(): string
    {
        return hash_hmac('sha256', (string) request()->userAgent(), config('app.key'));
    }
}
