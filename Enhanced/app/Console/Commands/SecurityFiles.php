<?php

namespace App\Console\Commands;

use App\Security\AuditLog;
use App\Security\IntegrityMonitor;
use Illuminate\Console\Command;

class SecurityFiles extends Command
{
    protected $signature = 'security:files {action : save or check}';
    protected $description = 'Save a hash of every project file, or check if a file was changed, added or removed';

    public function handle(): int
    {
        if ($this->argument('action') === 'save') {
            $this->info(IntegrityMonitor::saveBaseline() . ' files saved.');
            return self::SUCCESS;
        }
        $result = IntegrityMonitor::compare();
        if ($result === null) {
            $this->error('There is no saved list, or the list itself was changed. Run: php artisan security:files save');
            return self::FAILURE;
        }
        if (!array_filter($result)) {
            $this->info('No file was changed.');
            return self::SUCCESS;
        }
        foreach ($result as $kind => $files) {
            foreach ($files as $file) {
                $this->warn("$kind: $file");
            }
        }
        AuditLog::record('files.changed', array_map('count', $result));
        return self::FAILURE;
    }
}
