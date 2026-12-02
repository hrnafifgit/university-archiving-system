<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, array<string, string>>
     */
    private const INDEXES = [
        'employees' => [
            'is_active_record' => 'ix_employees_active_record',
            'exact_specialization_id' => 'ix_employees_exact_spec',
        ],
        'employee_decisions' => [
            'issue_date' => 'ix_decisions_issue_date',
            'decision_year' => 'ix_decisions_year',
            'is_valid' => 'ix_decisions_is_valid',
            'effective_end_date' => 'ix_decisions_eff_end_date',
        ],
        'documents' => [
            'created_at' => 'ix_docs_created_at',
            'decision_id' => 'ix_docs_decision',
            'qualification_id' => 'ix_docs_qualification',
        ],
        'change_requests' => [
            'submitted_at' => 'ix_change_requests_submitted_at',
            'requested_by_user_id' => 'ix_change_requests_requested_by',
        ],
        'audit_logs' => [
            'action_code' => 'ix_audit_action_code',
        ],
        'academic_rank_histories' => [
            'academic_rank_id' => 'ix_rank_hist_rank_id',
        ],
        'employment_records' => [
            'employment_status_id' => 'ix_employment_rec_status',
            'job_position_id' => 'ix_employment_rec_position',
            'job_title_id' => 'ix_employment_rec_title',
        ],
    ];

    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        foreach (self::INDEXES as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $indexName) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                if ($isPgsql) {
                    DB::statement("CREATE INDEX IF NOT EXISTS {$indexName} ON {$table} ({$column})");
                } elseif (! Schema::hasIndex($table, $indexName)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($column, $indexName): void {
                        $blueprint->index($column, $indexName);
                    });
                }
            }
        }

        if ($isPgsql && Schema::hasTable('app_users') && Schema::hasColumn('app_users', 'username')) {
            DB::statement('CREATE INDEX IF NOT EXISTS ix_app_users_username_lower ON app_users (LOWER(username))');
        }
    }

    public function down(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        if ($isPgsql) {
            DB::statement('DROP INDEX IF EXISTS ix_app_users_username_lower');
        }

        foreach (self::INDEXES as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $indexName) {
                if ($isPgsql) {
                    DB::statement("DROP INDEX IF EXISTS {$indexName}");
                } elseif (Schema::hasIndex($table, $indexName)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($indexName): void {
                        $blueprint->dropIndex($indexName);
                    });
                }
            }
        }
    }
};
