<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. كادر: إضافة العنوان والبريد الإلكتروني
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'address')) {
                $table->string('address', 255)->nullable()->after('phone_number');
            }
            if (! Schema::hasColumn('employees', 'email')) {
                $table->string('email', 180)->nullable()->after('address');
            }
        });

        // 2. القرار الإداري: الرقم السنوي، السنة، البيان + تحويل العلاقة مع الكادر إلى M:N (يشمل)
        Schema::table('employee_decisions', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_decisions', 'annual_number')) {
                $table->string('annual_number', 60)->nullable()->after('decision_number');
            }
            if (! Schema::hasColumn('employee_decisions', 'decision_year')) {
                $table->smallInteger('decision_year')->nullable()->after('annual_number');
            }
            if (! Schema::hasColumn('employee_decisions', 'statement')) {
                $table->text('statement')->nullable()->after('notes');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE employee_decisions ALTER COLUMN employee_id DROP NOT NULL;');
        }

        if (! Schema::hasTable('employee_decision_members')) {
            Schema::create('employee_decision_members', function (Blueprint $table) {
                $table->uuid('employee_id');
                $table->uuid('decision_id');
                $table->primary(['employee_id', 'decision_id']);

                $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
                $table->foreign('decision_id')->references('decision_id')->on('employee_decisions')->cascadeOnDelete();
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('
                    INSERT INTO employee_decision_members (employee_id, decision_id)
                    SELECT employee_id, decision_id
                    FROM employee_decisions
                    WHERE employee_id IS NOT NULL
                    ON CONFLICT DO NOTHING;
                ');
            } else {
                DB::table('employee_decision_members')->insertOrIgnore(
                    DB::table('employee_decisions')
                        ->whereNotNull('employee_id')
                        ->get(['employee_id', 'decision_id'])
                        ->map(fn ($r) => ['employee_id' => $r->employee_id, 'decision_id' => $r->decision_id])
                        ->all()
                );
            }
        }

        // 3. الدرجة الوظيفية: فصلها عن السجل الوظيفي العام وقصرها على الإداري بعلاقة تاريخية (ينال_درجة M:N)
        if (! Schema::hasTable('administrative_grade_histories')) {
            Schema::create('administrative_grade_histories', function (Blueprint $table) {
                $table->uuid('admin_grade_history_id')->primary()->default(DB::raw('gen_random_uuid()'));
                $table->uuid('employee_id');
                $table->uuid('job_grade_id');
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->boolean('is_current')->default(true);
                $table->timestampTz('created_at')->default(DB::raw('now()'));
                $table->timestampTz('updated_at')->default(DB::raw('now()'));

                $table->foreign('employee_id')->references('employee_id')->on('administrative_staff')->cascadeOnDelete();
                $table->foreign('job_grade_id')->references('job_grade_id')->on('job_grades')->restrictOnDelete();
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('CREATE INDEX ix_admin_grade_hist_emp ON administrative_grade_histories(employee_id, start_date DESC);');
                DB::statement('CREATE UNIQUE INDEX uq_current_admin_grade ON administrative_grade_histories(employee_id) WHERE is_current = TRUE AND end_date IS NULL;');

                // ترحيل الدرجات الوظيفية الحالية من السجل الوظيفي للإداريين مع الحفاظ على قيد السجل الحالي الواحد
                DB::statement('
                    INSERT INTO administrative_grade_histories (employee_id, job_grade_id, start_date, end_date, is_current, created_at, updated_at)
                    SELECT
                        er.employee_id,
                        er.job_grade_id,
                        er.start_date,
                        er.end_date,
                        (er.is_primary AND er.end_date IS NULL),
                        er.created_at,
                        er.updated_at
                    FROM employment_records er
                    INNER JOIN administrative_staff adm ON adm.employee_id = er.employee_id
                    WHERE er.job_grade_id IS NOT NULL
                    ORDER BY er.start_date DESC
                    ON CONFLICT DO NOTHING;
                ');
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP VIEW IF EXISTS v_employee_current_primary_employment CASCADE;');
        }

        if (Schema::hasColumn('employment_records', 'job_grade_id')) {
            Schema::table('employment_records', function (Blueprint $table) {
                $table->dropForeign(['job_grade_id']);
                $table->dropColumn('job_grade_id');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                CREATE OR REPLACE VIEW v_employee_current_primary_employment AS
                SELECT
                    e.employee_id,
                    e.employee_number,
                    e.full_name_ar,
                    e.is_active_record,
                    er.employment_record_id,
                    er.start_date AS employment_start_date,
                    eou.organizational_unit_id,
                    ou.unit_name_ar,
                    ou.unit_type,
                    es.status_name_ar,
                    jp.position_name_ar,
                    ar.rank_name_ar,
                    jt.title_name_ar,
                    jg.grade_name_ar,
                    ps.status_name_ar AS payroll_status_name,
                    CASE
                        WHEN acs.employee_id IS NOT NULL AND adm.employee_id IS NOT NULL THEN 'أكاديمي وإداري'
                        WHEN acs.employee_id IS NOT NULL THEN 'أكاديمي'
                        WHEN adm.employee_id IS NOT NULL THEN 'إداري'
                        WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد بالساعة'
                        ELSE 'غير محدد'
                    END AS computed_staff_type
                FROM employees e
                LEFT JOIN employee_organizational_units eou
                  ON eou.employee_id = e.employee_id
                 AND eou.is_primary_unit = TRUE
                 AND eou.end_date IS NULL
                LEFT JOIN organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
                LEFT JOIN employment_records er
                  ON er.employee_id = e.employee_id
                 AND er.is_primary = TRUE
                 AND er.end_date IS NULL
                LEFT JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id
                LEFT JOIN job_positions jp ON jp.job_position_id = er.job_position_id
                LEFT JOIN job_titles jt ON jt.job_title_id = er.job_title_id
                LEFT JOIN academic_staff acs ON acs.employee_id = e.employee_id
                LEFT JOIN academic_rank_histories arh
                  ON arh.employee_id = acs.employee_id
                 AND arh.is_current = TRUE
                 AND arh.end_date IS NULL
                LEFT JOIN academic_ranks ar ON ar.academic_rank_id = arh.academic_rank_id
                LEFT JOIN administrative_staff adm ON adm.employee_id = e.employee_id
                LEFT JOIN administrative_grade_histories agh
                  ON agh.employee_id = adm.employee_id
                 AND agh.is_current = TRUE
                 AND agh.end_date IS NULL
                LEFT JOIN job_grades jg ON jg.job_grade_id = agh.job_grade_id
                LEFT JOIN hourly_contractors hrc ON hrc.employee_id = e.employee_id
                LEFT JOIN LATERAL (
                    SELECT pr.*
                    FROM payroll_records pr
                    WHERE pr.employee_id = e.employee_id
                    ORDER BY pr.payroll_month DESC NULLS LAST, pr.created_at DESC
                    LIMIT 1
                ) latest_pay ON TRUE
                LEFT JOIN payroll_statuses ps ON ps.payroll_status_id = latest_pay.payroll_status_id;
            ");
        }

        // 4. المؤهل العلمي: نمط الدراسة + قرار الإيفاد (بقرار_إيفاد N:1)
        Schema::table('employee_qualifications', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_qualifications', 'study_mode')) {
                $table->string('study_mode', 30)->nullable()->after('grade_or_gpa'); // internal, external
            }
            if (! Schema::hasColumn('employee_qualifications', 'dispatch_decision_id')) {
                $table->uuid('dispatch_decision_id')->nullable()->after('study_mode');
                $table->foreign('dispatch_decision_id')
                    ->references('decision_id')
                    ->on('employee_decisions')
                    ->nullOnDelete();
            }
        });

        // 5. مستخدم النظام: مجال البيانات (all, self, academic, administrative, dispatched, legal)
        Schema::table('app_users', function (Blueprint $table) {
            if (! Schema::hasColumn('app_users', 'data_domain')) {
                $table->string('data_domain', 30)->default('all')->after('scope_unit_id');
            }
        });

        // 6. ربط مشغلات التدقيق التقنية على الجداول الجديدة
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                CREATE TRIGGER trg_audit_administrative_grade_histories
                AFTER INSERT OR UPDATE OR DELETE ON administrative_grade_histories
                FOR EACH ROW EXECUTE FUNCTION fn_uas_audit_trigger('admin_grade_history_id');
            ");
            DB::statement("
                CREATE TRIGGER trg_audit_employee_decision_members
                AFTER INSERT OR UPDATE OR DELETE ON employee_decision_members
                FOR EACH ROW EXECUTE FUNCTION fn_uas_audit_trigger('decision_id');
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS trg_audit_employee_decision_members ON employee_decision_members;');
            DB::statement('DROP TRIGGER IF EXISTS trg_audit_administrative_grade_histories ON administrative_grade_histories;');
            DB::statement('DROP VIEW IF EXISTS v_employee_current_primary_employment CASCADE;');
        }

        Schema::table('app_users', function (Blueprint $table) {
            if (Schema::hasColumn('app_users', 'data_domain')) {
                $table->dropColumn('data_domain');
            }
        });

        Schema::table('employee_qualifications', function (Blueprint $table) {
            if (Schema::hasColumn('employee_qualifications', 'dispatch_decision_id')) {
                $table->dropForeign(['dispatch_decision_id']);
                $table->dropColumn('dispatch_decision_id');
            }
            if (Schema::hasColumn('employee_qualifications', 'study_mode')) {
                $table->dropColumn('study_mode');
            }
        });

        if (! Schema::hasColumn('employment_records', 'job_grade_id')) {
            Schema::table('employment_records', function (Blueprint $table) {
                $table->uuid('job_grade_id')->nullable()->after('job_title_id');
                $table->foreign('job_grade_id')->references('job_grade_id')->on('job_grades')->nullOnDelete();
            });
        }

        Schema::dropIfExists('administrative_grade_histories');
        Schema::dropIfExists('employee_decision_members');

        Schema::table('employee_decisions', function (Blueprint $table) {
            foreach (['statement', 'decision_year', 'annual_number'] as $col) {
                if (Schema::hasColumn('employee_decisions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            foreach (['email', 'address'] as $col) {
                if (Schema::hasColumn('employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
