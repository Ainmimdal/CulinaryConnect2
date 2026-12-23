<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Asks for the password again before a sensitive change. Wrong tries are counted like failed logins. */
class PasswordCheck
{
    public static function orFail(User $user, ?string $password, string $field): void
    {
        if ($wait = LoginGuard::secondsLocked('confirm', (string) $user->id)) {
            throw ValidationException::withMessages([$field => "Too many wrong tries. Try again in $wait seconds."]);
        }
        if (!Hash::check((string) $password, $user->getAuthPassword())) {
            LoginGuard::fail('confirm', (string) $user->id);
            AuditLog::record('password.confirm_failed');
            throw ValidationException::withMessages([$field => 'Your current password is not correct.']);
        }
        LoginGuard::clear('confirm', (string) $user->id);
    }
}
