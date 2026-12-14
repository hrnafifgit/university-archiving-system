<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_users', function (Blueprint $table): void {
            if (! Schema::hasColumn('app_users', 'failed_login_attempts')) {
                $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            }
            if (! Schema::hasColumn('app_users', 'locked_until')) {
                $table->timestampTz('locked_until')->nullable();
            }
            if (! Schema::hasColumn('app_users', 'password_changed_at')) {
                $table->timestampTz('password_changed_at')->nullable();
            }
            if (! Schema::hasColumn('app_users', 'force_password_change')) {
                $table->boolean('force_password_change')->default(false);
            }
            if (! Schema::hasColumn('app_users', 'two_factor_enabled')) {
                $table->boolean('two_factor_enabled')->default(false);
            }
            if (! Schema::hasColumn('app_users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable();
            }
            if (! Schema::hasColumn('app_users', 'session_timeout_minutes')) {
                $table->unsignedSmallInteger('session_timeout_minutes')->nullable();
            }
        });
    }

    public function down(): void
    {
        $cols = array_values(array_filter([
            'failed_login_attempts',
            'locked_until',
            'password_changed_at',
            'force_password_change',
            'two_factor_enabled',
            'two_factor_secret',
            'session_timeout_minutes',
        ], static fn (string $c): bool => Schema::hasColumn('app_users', $c)));

        if ($cols !== []) {
            Schema::table('app_users', function (Blueprint $table) use ($cols): void {
                $table->dropColumn($cols);
            });
        }
    }
};
