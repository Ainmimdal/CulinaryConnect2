<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\AuditLog;
use App\Security\LoginGuard;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    // Only the login form and the logout come from the framework. login() below is our own.
    use AuthenticatesUsers;

    // Hash of a random text nobody knows. Checked when the email does not exist, so both cases take the same time.
    private const FAKE_HASH = '$2y$12$77Jucm9nKTPdfqLIxg5CS.z2lnBxmlV2DAE1wkzRi.hD5haN7dQre';

    protected $redirectTo = '/';

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $ip = (string) $request->ip();

        // 1. Locked? Then do not even look at the password.
        if ($wait = max(LoginGuard::secondsLocked('account', $email), LoginGuard::secondsLocked('ip', $ip))) {
            AuditLog::record('login.locked', ['email' => $email]);
            $this->refuse("Too many failed logins. Try again in $wait seconds.");
        }

        // 2. Same message and same amount of work for a wrong email, a wrong password and a suspended account.
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        $correct = Hash::check($data['password'], $user?->getAuthPassword() ?? self::FAKE_HASH);
        if (!$user || !$correct || $user->suspended_at) {
            $lock = max(LoginGuard::fail('account', $email), LoginGuard::fail('ip', $ip));
            AuditLog::record('login.failed', ['email' => $email, 'locked_for' => $lock]);
            $this->refuse('The email or password is not correct.');
        }

        // 3. With two-factor on, the user is not logged in yet. Only a note is kept in the session.
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            session(['login_waiting' => ['id' => $user->id, 'version' => $user->session_version, 'until' => now()->timestamp + 300]]);
            return redirect()->route('two-factor.code');
        }
        return self::finish($user, 'password');
    }

    /** Last step of every login, also used by TwoFactorController. */
    public static function finish(User $user, string $method)
    {
        $last = DB::table('security_logs')->where('event', 'login.ok')->where('user_id', $user->id)->orderByDesc('id')->first();
        LoginGuard::clear('account', mb_strtolower($user->email));
        Auth::login($user);
        AuditLog::record('login.ok', ['method' => $method]);
        $notice = $last ? "Your last login was on $last->created_at UTC from $last->ip." : 'Welcome!';
        return redirect()->intended('/')->with('notice', $notice);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }

    protected function loggedOut(Request $request)
    {
        return redirect()->route('login')->with('notice', 'You are logged out.');
    }
}
