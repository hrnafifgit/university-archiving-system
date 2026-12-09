<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * مواءمة قاعدة البيانات مع التحديثات الأخيرة في مخطط ERD-MAIN:
     * 1. حالة الاعتماد في جدول الكادر (employees.approval_status).
     * 2. تعميم متعاقد (hourly_contractors) وإضافة الكيان الضعيف (contractor_contracts).
     * 3. ربط الوثائق بعقود المتعاقدين (documents.contract_id).
     * 4. توسيع طلب التعديل إلى طلب اعتماد وتعديل (request_type, competent_authority, request_channel).
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. إضافة حالة الاعتماد إلى الكادر
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'approval_status')) {
                $table->string('approval_status', 30)->default('approved')->index();
            }
        });

        // 2. تعميم متعاقد (hourly_contractors)
        Schema::table('hourly_contractors', function (Blueprint $table) {
            if (! Schema::hasColumn('hourly_contractors', 'first_contract_date')) {
                $table->date('first_contract_date')->nullable();
            }
            if (! Schema::hasColumn('hourly_contractors', 'job_classification')) {
                $table->string('job_classification', 30)->nullable();
            }
        });

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE hourly_contractors ALTER COLUMN contract_start_date DROP NOT NULL;');
        }

        // 3. إنشاء الكيان الضعيف: عقد متعاقد (contractor_contracts)
        if (! Schema::hasTable('contractor_contracts')) {
            Schema::create('contractor_contracts', function (Blueprint $table) use ($driver) {
                $table->uuid('contract_id')->primary();
                $table->uuid('employee_id');
                $table->string('contract_number', 60)->nullable();
                $table->string('wage_system', 20)->default('hourly'); // monthly | hourly
                $table->decimal('approved_wage', 12, 2)->nullable();
                $table->smallInteger('weekly_hours')->nullable();
                $table->date('contract_start_date');
                $table->date('contract_end_date')->nullable();
                $table->text('notes')->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->foreign('employee_id')
                    ->references('employee_id')
                    ->on('hourly_contractors')
                    ->cascadeOnDelete();

                $table->index(['employee_id', 'contract_start_date'], 'ix_contractor_contracts_emp_start');
                $table->index('contract_end_date', 'ix_contractor_contracts_end_date');

                if ($driver === 'pgsql') {
                    // default UUID handled cleanly by HasUuids or DB
                }
            });

            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE contractor_contracts ALTER COLUMN contract_id SET DEFAULT gen_random_uuid();');
                DB::statement("
                    CREATE TRIGGER trg_audit_contractor_contracts
                    AFTER INSERT OR UPDATE OR DELETE ON contractor_contracts
                    FOR EACH ROW EXECUTE FUNCTION fn_uas_audit_trigger('contract_id');
                ");
            }
        }

        // ترحيل العقود القائمة من hourly_contractors إلى contractor_contracts دون فقدان أي بيانات
        $existingContractors = DB::table('hourly_contractors')
            ->whereNotNull('contract_start_date')
            ->get();

        foreach ($existingContractors as $row) {
            $alreadyExists = DB::table('contractor_contracts')
                ->where('employee_id', $row->employee_id)
                ->where('contract_start_date', $row->contract_start_date)
                ->exists();

            if (! $alreadyExists) {
                DB::table('contractor_contracts')->insert([
                    'contract_id' => (string) Str::uuid(),
                    'employee_id' => $row->employee_id,
                    'wage_system' => 'hourly',
                    'weekly_hours' => $row->weekly_hours,
                    'contract_start_date' => $row->contract_start_date,
                    'contract_end_date' => $row->contract_end_date,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            }

            if (empty($row->first_contract_date)) {
                DB::table('hourly_contractors')
                    ->where('employee_id', $row->employee_id)
                    ->update(['first_contract_date' => $row->contract_start_date]);
            }
        }

        // 4. ربط الوثائق بعقد المتعاقد (تثبت عقداً)
        Schema::table('documents', function (Blueprint $table) {
            if (! Schema::hasColumn('documents', 'contract_id')) {
                $table->uuid('contract_id')->nullable()->after('decision_id');
                $table->foreign('contract_id')
                    ->references('contract_id')
                    ->on('contractor_contracts')
                    ->nullOnDelete();
                $table->index('contract_id', 'ix_documents_contract');
            }
        });

        // 5. توسيع طلب التعديل إلى طلب اعتماد وتعديل
        Schema::table('change_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('change_requests', 'request_type')) {
                $table->string('request_type', 40)->default('modification')->after('requested_by_user_id');
            }
            if (! Schema::hasColumn('change_requests', 'competent_authority')) {
                $table->string('competent_authority', 40)->nullable()->after('change_category');
            }
            if (! Schema::hasColumn('change_requests', 'request_channel')) {
                $table->string('request_channel', 30)->default('web_portal')->after('competent_authority');
            }
            $table->index(['request_type', 'competent_authority'], 'ix_change_requests_type_auth');
        });
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropIndex('ix_change_requests_type_auth');
            foreach (['request_type', 'competent_authority', 'request_channel'] as $col) {
                if (Schema::hasColumn('change_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('documents', function (Blueprint $table) {
            if (Schema::hasColumn('documents', 'contract_id')) {
                $table->dropForeign(['contract_id']);
                $table->dropIndex('ix_documents_contract');
                $table->dropColumn('contract_id');
            }
        });

        if ($driver === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS trg_audit_contractor_contracts ON contractor_contracts;');
        }
        Schema::dropIfExists('contractor_contracts');

        Schema::table('hourly_contractors', function (Blueprint $table) {
            foreach (['first_contract_date', 'job_classification'] as $col) {
                if (Schema::hasColumn('hourly_contractors', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'approval_status')) {
                $table->dropColumn('approval_status');
            }
        });
    }
};
