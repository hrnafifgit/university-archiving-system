<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('unit_types')) {
            Schema::create('unit_types', function (Blueprint $table) {
                $table->smallIncrements('unit_type_id');
                $table->string('type_code', 30)->unique();
                $table->string('type_name_ar', 100)->unique();
                $table->string('type_name_en', 100)->nullable();
                $table->boolean('is_top_branch')->default(false);
                $table->smallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
            });
        }

        $defaults = [
            ['type_code' => 'university', 'type_name_ar' => 'جامعة', 'type_name_en' => 'University', 'is_top_branch' => false, 'sort_order' => 1],
            ['type_code' => 'faculty', 'type_name_ar' => 'كلية', 'type_name_en' => 'Faculty', 'is_top_branch' => true, 'sort_order' => 2],
            ['type_code' => 'college', 'type_name_ar' => 'كلية فرعية', 'type_name_en' => 'College', 'is_top_branch' => true, 'sort_order' => 3],
            ['type_code' => 'center', 'type_name_ar' => 'مركز', 'type_name_en' => 'Center', 'is_top_branch' => true, 'sort_order' => 4],
            ['type_code' => 'institute', 'type_name_ar' => 'معهد', 'type_name_en' => 'Institute', 'is_top_branch' => true, 'sort_order' => 5],
            ['type_code' => 'administration', 'type_name_ar' => 'إدارة عامة', 'type_name_en' => 'Administration', 'is_top_branch' => true, 'sort_order' => 6],
            ['type_code' => 'department', 'type_name_ar' => 'قسم علمي / إداري', 'type_name_en' => 'Department', 'is_top_branch' => false, 'sort_order' => 7],
            ['type_code' => 'office', 'type_name_ar' => 'مكتب', 'type_name_en' => 'Office', 'is_top_branch' => false, 'sort_order' => 8],
            ['type_code' => 'unit', 'type_name_ar' => 'وحدة', 'type_name_en' => 'Unit', 'is_top_branch' => false, 'sort_order' => 9],
            ['type_code' => 'other', 'type_name_ar' => 'أخرى', 'type_name_en' => 'Other', 'is_top_branch' => false, 'sort_order' => 99],
        ];

        foreach ($defaults as $row) {
            DB::table('unit_types')->updateOrInsert(
                ['type_code' => $row['type_code']],
                array_merge($row, ['is_active' => true])
            );
        }

        if (Schema::hasColumn('organizational_units', 'unit_type')) {
            $existingDistinct = DB::table('organizational_units')
                ->whereNotNull('unit_type')
                ->distinct()
                ->pluck('unit_type');

            foreach ($existingDistinct as $code) {
                $codeStr = trim((string) $code);
                if ($codeStr === '') {
                    continue;
                }
                if (! DB::table('unit_types')->where('type_code', $codeStr)->exists()) {
                    DB::table('unit_types')->insert([
                        'type_code' => $codeStr,
                        'type_name_ar' => $codeStr,
                        'type_name_en' => ucfirst($codeStr),
                        'is_top_branch' => false,
                        'sort_order' => 50,
                        'is_active' => true,
                    ]);
                }
            }
        }

        if (! Schema::hasColumn('organizational_units', 'unit_type_id')) {
            Schema::table('organizational_units', function (Blueprint $table) {
                $table->smallInteger('unit_type_id')->nullable()->after('unit_name_en');
            });
        }

        if (Schema::hasColumn('organizational_units', 'unit_type')) {
            DB::statement('
                UPDATE organizational_units ou
                SET unit_type_id = ut.unit_type_id
                FROM unit_types ut
                WHERE LOWER(TRIM(ou.unit_type)) = LOWER(TRIM(ut.type_code))
                  AND ou.unit_type_id IS NULL
            ');

            $otherId = DB::table('unit_types')->where('type_code', 'other')->value('unit_type_id');
            if ($otherId) {
                DB::table('organizational_units')
                    ->whereNull('unit_type_id')
                    ->update(['unit_type_id' => $otherId]);
            }
        }

        DB::statement('ALTER TABLE organizational_units ALTER COLUMN unit_type_id SET NOT NULL');
        DB::statement('
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = \'fk_organizational_units_unit_type\'
                ) THEN
                    ALTER TABLE organizational_units
                    ADD CONSTRAINT fk_organizational_units_unit_type
                    FOREIGN KEY (unit_type_id) REFERENCES unit_types(unit_type_id) ON DELETE RESTRICT;
                END IF;
            END $$;
        ');
        DB::statement('CREATE INDEX IF NOT EXISTS ix_org_units_unit_type_id ON organizational_units(unit_type_id)');

        // إعادة بناء الـ View لقراءة نوع الوحدة عبر جدول unit_types قبل حذف العمود النصي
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
                ut.type_code AS unit_type,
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
            LEFT JOIN unit_types ut ON ut.unit_type_id = ou.unit_type_id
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

        if (Schema::hasColumn('organizational_units', 'unit_type')) {
            Schema::table('organizational_units', function (Blueprint $table) {
                $table->dropColumn('unit_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('organizational_units', 'unit_type')) {
            Schema::table('organizational_units', function (Blueprint $table) {
                $table->string('unit_type', 30)->nullable()->after('unit_name_en');
            });

            DB::statement('
                UPDATE organizational_units ou
                SET unit_type = ut.type_code
                FROM unit_types ut
                WHERE ou.unit_type_id = ut.unit_type_id
            ');

            DB::statement("UPDATE organizational_units SET unit_type = 'other' WHERE unit_type IS NULL");
            DB::statement('ALTER TABLE organizational_units ALTER COLUMN unit_type SET NOT NULL');
        }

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

        DB::statement('DROP INDEX IF EXISTS ix_org_units_unit_type_id');
        DB::statement('ALTER TABLE organizational_units DROP CONSTRAINT IF EXISTS fk_organizational_units_unit_type');

        if (Schema::hasColumn('organizational_units', 'unit_type_id')) {
            Schema::table('organizational_units', function (Blueprint $table) {
                $table->dropColumn('unit_type_id');
            });
        }

        Schema::dropIfExists('unit_types');
    }
};
