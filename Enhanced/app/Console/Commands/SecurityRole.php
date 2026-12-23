<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Security\AuditLog;
use Illuminate\Console\Command;

class SecurityRole extends Command
{
    protected $signature = 'security:role {email} {role}';
    protected $description = 'Give a user a role. Use it once to make the first admin.';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        $role = $this->argument('role');
        if (!$user || !array_key_exists($role, config('security.roles'))) {
            $this->error('Unknown user or role. Roles: ' . implode(', ', array_keys(config('security.roles'))));
            return self::FAILURE;
        }
        $user->role = $role;
        $user->endAllSessions();
        AuditLog::record('role.changed', ['user' => $user->id, 'to' => $role, 'by' => 'command line']);
        $this->info("$user->email is now $role.");
        return self::SUCCESS;
    }
}
