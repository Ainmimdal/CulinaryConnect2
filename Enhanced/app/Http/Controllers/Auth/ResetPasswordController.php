<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\StrongPassword;
use App\Security\AuditLog;
use App\Security\LoginGuard;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    use ResetsPasswords;

    protected $redirectTo = '/login';

    protected function rules()
    {
        $email = request()->input('email');
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', new StrongPassword(is_string($email) ? [$email] : [])],
        ];
    }

    // Called only after the token was accepted. The user is not logged in here (the framework does that),
    // because it would skip the two-factor step.
    protected function resetPassword($user, $password)
    {
        if (StrongPassword::wasUsedBefore($user, $password)) {
            throw ValidationException::withMessages(['password' => 'You used this password before. Choose a new one.']);
        }
        $user->password = Hash::make($password);
        $user->endAllSessions();
        LoginGuard::clear('account', mb_strtolower($user->email));
        AuditLog::record('password.reset', [], $user->id);
    }

    protected function sendResetResponse(Request $request, $response)
    {
        return redirect()->route('login')->with('notice', 'Your password was changed. Please log in.');
    }

    protected function sendResetFailedResponse(Request $request, $response)
    {
        return back()->withErrors(['email' => 'This reset link is not valid or is too old.']);
    }
}
