<?php

namespace App\Console\Commands;

use App\Security\AuditLog;
use Illuminate\Console\Command;

class SecurityLog extends Command
{
    protected $signature = 'security:log';
    protected $description = 'Check that nobody changed the security log';

    public function handle(): int
    {
        $row = AuditLog::firstBrokenRow();
        $row ? $this->error("The log was changed at or before row $row.") : $this->info('The security log is intact.');
        return $row ? self::FAILURE : self::SUCCESS;
    }
}
