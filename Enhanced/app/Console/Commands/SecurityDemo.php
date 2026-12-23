<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Security\LoginGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SecurityDemo extends Command
{
    protected $signature = 'security:demo';
    protected $description = 'Create or reset the demo accounts and print a new random password (not in production)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Demo accounts are not allowed in production.');
            return self::FAILURE;
        }
        $password = 'Kuali-' . random_int(1000, 9999) . '-' . ucfirst(bin2hex(random_bytes(3)));
        foreach (['admin' => 'admin', 'moderator' => 'moderator', 'alice' => 'member', 'bob' => 'member'] as $name => $role) {
            $user = User::firstOrNew(['email' => "$name@demo.test"]);
            $user->name = ucfirst($name);
            $user->password = Hash::make($password);
            $user->role = $role;
            $user->suspended_at = null;
            $user->two_factor_secret = null;
            $user->two_factor_recovery = null;
            $user->two_factor_last_step = 0;
            $user->endAllSessions();
            LoginGuard::clear('account', $user->email);
            LoginGuard::clear('code', (string) $user->id);
            LoginGuard::clear('confirm', (string) $user->id);
            $this->line("$user->email ($role)");
        }
        LoginGuard::clear('ip', '127.0.0.1');
        $this->info("Password for all four: $password");
        return self::SUCCESS;
    }
}
