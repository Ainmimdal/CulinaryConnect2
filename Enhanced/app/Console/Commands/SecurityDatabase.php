<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;

class SecurityDatabase extends Command
{
    protected $signature = 'security:database {action : setup or check} {--seed : Also add the sample recipes}';
    protected $description = 'setup: make the MySQL database and its two accounts. check: prove what the website account cannot do';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'setup' => $this->setup(),
            'check' => $this->check(),
            default => $this->wrongAction(),
        };
    }

    private function wrongAction(): int
    {
        $this->error('Use setup or check.');
        return self::FAILURE;
    }

    private function setup(): int
    {
        $host = config('database.connections.mysql.host');
        $port = config('database.connections.mysql.port');
        $root = (string) $this->secret('MySQL root password (on a new XAMPP it is empty, just press Enter)');
        try {
            $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", 'root', $root, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException) {
            $this->error('Cannot log in to MySQL as root. Is MySQL started in XAMPP, and is the password right?');
            return self::FAILURE;
        }

        // Both passwords are random. The website password goes to .env, the migration password is never saved.
        $app = bin2hex(random_bytes(24));
        $migrate = bin2hex(random_bytes(24));
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(database_path('least_privilege.sql')));
        $sql = str_replace(['CHANGE_ME_APP_PASSWORD', 'CHANGE_ME_MIGRATE_PASSWORD'], [$app, $migrate], $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }

        $this->saveEnv([
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => $host, 'DB_PORT' => $port,
            'DB_DATABASE' => 'culinaryconnect', 'DB_USERNAME' => 'culinary_app', 'DB_PASSWORD' => $app,
        ]);

        config(['database.connections.mysql_migrate' => array_merge(config('database.connections.mysql'), [
            'database' => 'culinaryconnect', 'username' => 'culinary_migrate', 'password' => $migrate,
        ])]);
        $result = $this->call('migrate', ['--database' => 'mysql_migrate', '--force' => true, '--seed' => $this->option('seed')]);
        if ($result === self::SUCCESS) {
            $this->info('Done. The website now uses the account culinary_app.');
        }
        return $result;
    }

    private function check(): int
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            $this->error('The website is not using MySQL.');
            return self::FAILURE;
        }
        $this->line('Account: ' . DB::scalar('select current_user()'));
        $this->line('Read recipes: allowed (' . DB::table('recipes')->count() . ' rows)');

        // If the account has too many rights, these only make and remove an empty test table.
        $safe = true;
        foreach ([
            'CREATE TABLE security_test (id INT)',
            'ALTER TABLE security_test ADD name INT',
            'DROP TABLE security_test',
            'SELECT * FROM mysql.user',
        ] as $sql) {
            try {
                DB::unprepared($sql);
                $this->error("$sql: ALLOWED, this account has too many rights");
                $safe = false;
            } catch (PDOException $e) {
                $denied = in_array($e->errorInfo[1] ?? 0, [1044, 1142]);
                $this->line("$sql: " . ($denied ? 'refused by MySQL' : 'failed for another reason'));
                $safe = $safe && $denied;
            }
        }
        $safe ? $this->info('The website account can only read and change data.') : $this->error('Check the rights of this account.');
        return $safe ? self::SUCCESS : self::FAILURE;
    }

    private function saveEnv(array $values): void
    {
        $file = app()->environmentFilePath();
        $env = file_get_contents($file);
        foreach ($values as $key => $value) {
            $env = preg_replace("/^(?:# ?)?$key=.*$/m", "$key=$value", $env, 1, $found);
            if (!$found) {
                $env .= "\n$key=$value";
            }
        }
        file_put_contents($file, $env);
    }
}
