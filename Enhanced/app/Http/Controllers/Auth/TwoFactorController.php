<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\AuditLog;
use App\Security\LoginGuard;
use App\Security\PasswordCheck;
use App\Security\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    // ---- second step of the login ----

    public function showCode()
    {
        return $this->waitingUser() ? view('auth.two-factor-code') : redirect()->route('login');
    }

    public function checkCode(Request $request)
    {
        $user = $this->waitingUser();
        if (!$user) {
            return redirect()->route('login')->with('notice', 'That took too long. Please log in again.');
        }
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $key = (string) $user->id;
        if (LoginGuard::secondsLocked('code', $key) || !($method = $this->accept($user, $request->input('code')))) {
            AuditLog::record('login.code_failed', [], $user->id);
            if (LoginGuard::secondsLocked('code', $key) || LoginGuard::fail('code', $key)) {
                session()->forget('login_waiting');
                return redirect()->route('login')->with('notice', 'Too many wrong codes. Please wait and log in again.');
            }
            throw ValidationException::withMessages(['code' => 'The code is not correct.']);
        }
        LoginGuard::clear('code', $key);
        session()->forget('login_waiting');
        return LoginController::finish($user->refresh(), $method);
    }

    // ---- turning it on and off ----

    public function settings()
    {
        $secret = null;
        if (!auth()->user()->hasTwoFactor()) {
            $secret = session('two_factor_new') ?? Totp::newSecret();
            session(['two_factor_new' => $secret]);
        }
        return view('auth.two-factor-settings', ['secret' => $secret]);
    }

    public function enable(Request $request)
    {
        $request->validate(['code' => ['required', 'digits:6'], 'current_password' => ['required', 'string', 'max:200']]);
        $user = $request->user();
        abort_if($user->hasTwoFactor() || !session('two_factor_new'), 403);
        PasswordCheck::orFail($user, $request->input('current_password'), 'current_password');

        // The code proves that the app on the phone has the right key before we start asking for it.
        $step = Totp::matchingStep(session('two_factor_new'), $request->input('code'));
        if (!$step) {
            throw ValidationException::withMessages(['code' => 'The code is not correct. Check the time on your phone.']);
        }
        $codes = array_map(fn () => bin2hex(random_bytes(5)), range(1, 8));
        $user->two_factor_secret = session('two_factor_new');
        $user->two_factor_recovery = array_map($this->hashRecovery(...), $codes);
        $user->two_factor_last_step = $step;
        $this->saveAndStay($request, $user);
        session()->forget('two_factor_new');
        AuditLog::record('two_factor.on');
        return redirect()->route('two-factor.settings')->with('recovery_codes', $codes);
    }

    public function disable(Request $request)
    {
        $request->validate(['current_password' => ['required', 'string', 'max:200']]);
        $user = $request->user();
        PasswordCheck::orFail($user, $request->input('current_password'), 'current_password');
        $user->two_factor_secret = null;
        $user->two_factor_recovery = null;
        $this->saveAndStay($request, $user);
        AuditLog::record('two_factor.off');
        return redirect()->route('two-factor.settings')->with('notice', 'Two-factor login is off.');
    }

    private function saveAndStay(Request $request, User $user): void
    {
        $user->endAllSessions();
        $request->session()->regenerate();
        session(['guard.version' => $user->session_version]); // keep only this browser logged in
    }

    private function waitingUser(): ?User
    {
        $waiting = session('login_waiting');
        if (!$waiting || $waiting['until'] < now()->timestamp) {
            return null;
        }
        $user = User::find($waiting['id']);
        return $user && !$user->suspended_at && $user->session_version == $waiting['version'] && $user->hasTwoFactor() ? $user : null;
    }

    /** Returns how the code was accepted, or null. A code works only once. */
    private function accept(User $user, string $code): ?string
    {
        $code = strtolower(preg_replace('/[\s-]/', '', $code));

        return DB::transaction(function () use ($user, $code) {
            $user = User::lockForUpdate()->find($user->id);
            if ($step = Totp::matchingStep($user->two_factor_secret, $code, $user->two_factor_last_step)) {
                $user->two_factor_last_step = $step;
                $user->save();
                return 'password + app code';
            }
            $left = array_values(array_diff($user->two_factor_recovery ?? [], [$this->hashRecovery($code)]));
            if (count($left) < count($user->two_factor_recovery ?? [])) {
                $user->two_factor_recovery = $left;
                $user->save();
                return 'password + recovery code';
            }
            return null;
        });
    }

    private function hashRecovery(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }
}
