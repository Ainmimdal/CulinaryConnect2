<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('member');
            $table->timestamp('suspended_at')->nullable();
            $table->unsignedInteger('session_version')->default(1);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->default(0);
        });

        Schema::create('password_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('password');
            $table->timestamp('created_at');
        });

        Schema::create('login_locks', function (Blueprint $table) {
            $table->string('lock_key', 64)->primary();
            $table->unsignedInteger('failures');
            $table->unsignedBigInteger('last_failed_at');
            $table->unsignedBigInteger('locked_until');
        });

        Schema::create('security_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event', 60)->index();
            // No foreign key on purpose: the log must stay the same when a user is deleted.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('details');
            $table->string('created_at', 19);
            $table->string('previous_hash', 64);
            $table->string('hash', 64);
        });

        // The database itself refuses to change or delete log rows.
        foreach (['UPDATE', 'DELETE'] as $action) {
            $name = 'security_logs_no_' . strtolower($action);
            match (DB::getDriverName()) {
                'sqlite' => DB::unprepared("CREATE TRIGGER $name BEFORE $action ON security_logs BEGIN SELECT RAISE(ABORT, 'security_logs is append only'); END"),
                'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER $name BEFORE $action ON security_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_logs is append only'"),
                default => null,
            };
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_logs');
        Schema::dropIfExists('login_locks');
        Schema::dropIfExists('password_histories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'suspended_at', 'session_version', 'two_factor_secret', 'two_factor_recovery', 'two_factor_last_step']);
        });
    }
};
