<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * فهارس مركبة لتسريع الاستعلامات المجمعة، الترتيب، والربط الهرمي على PostgreSQL.
     *
     * @var array<int, array{table: string, name: string, cols: string[], sql?: string}>
     */
    private const COMPOSITE_INDEXES = [
        [
            'table' => 'employee_organizational_units',
            'name' => 'ix_emp_org_primary_end',
            'cols' => ['employee_id', 'is_primary_unit', 'end_date'],
        ],
        [
            'table' => 'employee_organizational_units',
            'name' => 'ix_emp_org_unit_end',
            'cols' => ['organizational_unit_id', 'end_date'],
        ],
        [
            'table' => 'payroll_records',
            'name' => 'ix_payroll_emp_month_created',
            'cols' => ['employee_id', 'payroll_month', 'created_at'],
            'sql' => 'CREATE INDEX IF NOT EXISTS ix_payroll_emp_month_created ON payroll_records (employee_id, payroll_month DESC NULLS LAST, created_at DESC)',
        ],
        [
            'table' => 'employee_qualifications',
            'name' => 'ix_emp_qual_highest_grad',
            'cols' => ['employee_id', 'is_highest_qualification', 'graduation_date'],
            'sql' => 'CREATE INDEX IF NOT EXISTS ix_emp_qual_highest_grad ON employee_qualifications (employee_id, is_highest_qualification DESC, graduation_date DESC)',
        ],
        [
            'table' => 'employee_qualifications',
            'name' => 'ix_emp_qual_dispatch',
            'cols' => ['employee_id', 'dispatch_decision_id'],
        ],
        [
            'table' => 'document_versions',
            'name' => 'ix_doc_ver_doc_current',
            'cols' => ['document_id', 'is_current'],
        ],
        [
            'table' => 'contractor_contracts',
            'name' => 'ix_contracts_emp_start_end',
            'cols' => ['employee_id', 'contract_start_date', 'contract_end_date'],
            'sql' => 'CREATE INDEX IF NOT EXISTS ix_contracts_emp_start_end ON contractor_contracts (employee_id, contract_start_date DESC, contract_end_date)',
        ],
        [
            'table' => 'audit_logs',
            'name' => 'ix_audit_occurred_at',
            'cols' => ['occurred_at'],
            'sql' => 'CREATE INDEX IF NOT EXISTS ix_audit_occurred_at ON audit_logs (occurred_at DESC)',
        ],
        [
            'table' => 'change_requests',
            'name' => 'ix_cr_status_submitted',
            'cols' => ['status', 'submitted_at'],
        ],
        [
            'table' => 'academic_rank_histories',
            'name' => 'ix_rank_emp_current_end',
            'cols' => ['employee_id', 'is_current', 'end_date'],
        ],
        [
            'table' => 'employment_records',
            'name' => 'ix_emp_rec_emp_primary_end',
            'cols' => ['employee_id', 'is_primary', 'end_date'],
        ],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::COMPOSITE_INDEXES as $def) {
            if (! Schema::hasTable($def['table'])) {
                continue;
            }
            $allColsExist = true;
            foreach ($def['cols'] as $col) {
                if (! Schema::hasColumn($def['table'], $col)) {
                    $allColsExist = false;
                    break;
                }
            }
            if (! $allColsExist) {
                continue;
            }

            $sql = $def['sql'] ?? sprintf(
                'CREATE INDEX IF NOT EXISTS %s ON %s (%s)',
                $def['name'],
                $def['table'],
                implode(', ', $def['cols'])
            );
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::COMPOSITE_INDEXES as $def) {
            DB::statement("DROP INDEX IF EXISTS {$def['name']}");
        }
    }
};
