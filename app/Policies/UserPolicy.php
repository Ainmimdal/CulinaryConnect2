<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** A user can only edit their own profile and change their own password. */
    public function update(User $user, User $target): bool
    {
        return $user->id === $target->id;
    }
}
