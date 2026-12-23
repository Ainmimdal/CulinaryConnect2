<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Emails are private: only the owner and people who manage users can see them. */
    public function viewEmail(User $user, User $target): bool
    {
        return $user->id === $target->id || $user->may('users.manage');
    }

    /** A user can only edit their own profile and change their own password. */
    public function update(User $user, User $target): bool
    {
        return $user->id === $target->id;
    }
}
