<?php

namespace App\Console\Commands;

use App\Security\QueryFirewall;
use Illuminate\Console\Command;

class SecuritySql extends Command
{
    protected $signature = 'security:sql {statement}';
    protected $description = 'Show if the query firewall would allow a statement (the statement is not run)';

    public function handle(): int
    {
        $problem = QueryFirewall::problem($this->argument('statement'));
        $problem ? $this->error("Refused: $problem") : $this->info('Allowed');
        return $problem ? self::FAILURE : self::SUCCESS;
    }
}
