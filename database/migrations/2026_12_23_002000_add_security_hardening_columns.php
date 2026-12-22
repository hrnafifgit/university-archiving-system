<?php

use App\Services\EncryptionAtRestService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'national_id_hash')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->string('national_id_hash', 64)->nullable()->index('idx_employees_national_id_hash');
            });

            if (config('app.key')) {
                DB::table('employees')
                    ->whereNotNull('national_id')
                    ->orderBy('employee_id')
                    ->chunk(200, function ($rows): void {
                        foreach ($rows as $row) {
                            try {
                                $plain = EncryptionAtRestService::decryptString((string) $row->national_id, 'pii');
                                $hash = EncryptionAtRestService::blindIndex($plain, 'pii');
                                if ($hash !== null) {
                                    DB::table('employees')
                                        ->where('employee_id', $row->employee_id)
                                        ->update(['national_id_hash' => $hash]);
                                }
                            } catch (\Throwable) {
                                // Skip unreadable legacy entries during migration
                            }
                        }
                    });
            }
        }

        if (Schema::hasTable('audit_logs') && ! Schema::hasColumn('audit_logs', 'action_result')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->string('action_result', 16)->default('success')->index('idx_audit_logs_action_result');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'national_id_hash')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->dropIndex('idx_employees_national_id_hash');
                $table->dropColumn('national_id_hash');
            });
        }

        if (Schema::hasTable('audit_logs') && Schema::hasColumn('audit_logs', 'action_result')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->dropIndex('idx_audit_logs_action_result');
                $table->dropColumn('action_result');
            });
        }
    }
};
