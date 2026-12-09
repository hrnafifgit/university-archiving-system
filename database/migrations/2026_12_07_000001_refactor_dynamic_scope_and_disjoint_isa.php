<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. دعم النطاق الديناميكي على جدول أنواع الوحدات (unit_types)
        if (! Schema::hasColumn('unit_types', 'is_scope_enabled')) {
            Schema::table('unit_types', function (Blueprint $table) {
                $table->boolean('is_scope_enabled')->default(false)->after('is_top_branch');
            });
        }

        DB::table('unit_types')
            ->whereIn(DB::raw('LOWER(type_code)'), ['university', 'faculty', 'college', 'center', 'institute', 'administration'])
            ->update(['is_scope_enabled' => true]);

        DB::table('unit_types')
            ->whereIn(DB::raw('LOWER(type_code)'), ['department', 'unit', 'office', 'other'])
            ->update(['is_scope_enabled' => false]);

        // 2. إضافة مؤشر مدير الوحدة التنظيمية الوحيد (شخص واحد نشط فقط لكل وحدة) على app_users
        if (! Schema::hasColumn('app_users', 'is_unit_manager')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->boolean('is_unit_manager')->default(false)->after('scope_unit_id');
            });
        }

        // تعيين المستخدمين المرتبطين بوحدات حالياً كمديري وحدات إذا كانوا وحيدين على كل وحدة
        $unitUsers = DB::table('app_users')
            ->whereNotNull('scope_unit_id')
            ->where('is_active', true)
            ->orderBy('created_at')
            ->get(['user_id', 'scope_unit_id']);

        $seenUnits = [];
        foreach ($unitUsers as $u) {
            if (! isset($seenUnits[$u->scope_unit_id])) {
                $seenUnits[$u->scope_unit_id] = true;
                DB::table('app_users')
                    ->where('user_id', $u->user_id)
                    ->update(['is_unit_manager' => true]);
            }
        }

        DB::statement('DROP INDEX IF EXISTS uq_active_unit_manager;');
        DB::statement('
            CREATE UNIQUE INDEX uq_active_unit_manager
            ON app_users (scope_unit_id)
            WHERE is_unit_manager = TRUE AND is_active = TRUE AND scope_unit_id IS NOT NULL;
        ');

        // 3. توحيد فئات التصنيف النوعي إلى (أكاديمي / إداري / الكل) وإزالة (متقاعدين) كفئة عزل مستقلة
        $roles = DB::table('app_roles')->get(['role_id', 'role_code', 'default_scope_level', 'allowed_staff_types']);
        foreach ($roles as $role) {
            $types = json_decode((string) ($role->allowed_staff_types ?? '[]'), true);
            $cleaned = is_array($types) ? array_values(array_filter(
                $types,
                fn ($t) => in_array((string) $t, ['all', 'academic', 'administrative'], true)
            )) : [];

            if ($role->role_code === 'EMPLOYEE_SELF' || $role->default_scope_level === 'self') {
                $cleaned = [];
            } elseif (empty($cleaned)) {
                $cleaned = $role->role_code === 'HR_MANAGER' ? ['administrative'] : ['all'];
            } elseif (count($cleaned) >= 2 && in_array('academic', $cleaned, true) && in_array('administrative', $cleaned, true)) {
                $cleaned = ['all'];
            }

            DB::table('app_roles')
                ->where('role_id', $role->role_id)
                ->update(['allowed_staff_types' => json_encode($cleaned)]);
        }

        $users = DB::table('app_users')->get(['user_id', 'scope_level', 'data_domain', 'allowed_staff_types']);
        foreach ($users as $user) {
            $types = json_decode((string) ($user->allowed_staff_types ?? '[]'), true);
            $cleaned = is_array($types) ? array_values(array_filter(
                $types,
                fn ($t) => in_array((string) $t, ['all', 'academic', 'administrative'], true)
            )) : [];

            if ($user->scope_level === 'self') {
                $cleaned = [];
                $domain = 'self';
            } else {
                if (empty($cleaned)) {
                    $cleaned = match ($user->data_domain) {
                        'academic', 'dispatched' => ['academic'],
                        'administrative', 'contractor' => ['administrative'],
                        default => ['all'],
                    };
                } elseif (in_array('all', $cleaned, true) || (in_array('academic', $cleaned, true) && in_array('administrative', $cleaned, true))) {
                    $cleaned = ['all'];
                }

                $domain = match ($cleaned) {
                    ['academic'] => 'academic',
                    ['administrative'] => 'administrative',
                    default => 'all',
                };
            }

            DB::table('app_users')
                ->where('user_id', $user->user_id)
                ->update([
                    'allowed_staff_types' => json_encode($cleaned),
                    'data_domain' => $domain,
                ]);
        }

        // 4. توحيد السجلات المزدوجة القائمة في جدول واحد فقط مع توثيق الازدواج في الملاحظات
        $dualEmployeeIds = DB::table('academic_staff as a')
            ->join('administrative_staff as b', 'a.employee_id', '=', 'b.employee_id')
            ->pluck('a.employee_id')
            ->all();

        foreach ($dualEmployeeIds as $empId) {
            $emp = DB::table('employees')->where('employee_id', $empId)->first(['employee_id', 'notes']);
            $existingNotes = trim((string) ($emp->notes ?? ''));
            $dualTag = '[مزدوج: يمارس مهاماً أكاديمية وإدارية]';
            if (! str_contains($existingNotes, 'مزدوج')) {
                $newNotes = $existingNotes !== '' ? $existingNotes."\n".$dualTag : $dualTag;
                DB::table('employees')->where('employee_id', $empId)->update(['notes' => $newNotes]);
            }
            DB::table('administrative_staff')->where('employee_id', $empId)->delete();
        }

        // التأكد من عدم وجود تداخل بين المتعاقدين والدائمين
        $hourlyOverlapIds = DB::table('hourly_contractors as h')
            ->where(function ($q) {
                $q->whereExists(fn ($a) => $a->from('academic_staff as acs')->whereColumn('acs.employee_id', 'h.employee_id'))
                    ->orWhereExists(fn ($b) => $b->from('administrative_staff as adm')->whereColumn('adm.employee_id', 'h.employee_id'));
            })
            ->pluck('h.employee_id')
            ->all();
        if (! empty($hourlyOverlapIds)) {
            DB::table('hourly_contractors')->whereIn('employee_id', $hourlyOverlapIds)->delete();
        }

        // 5. توحيد تصنيف المتعاقدين إلى ('academic' | 'administrative') فقط مع قيد CHECK
        DB::statement('ALTER TABLE hourly_contractors DROP CONSTRAINT IF EXISTS chk_hourly_contractors_job_classification;');
        DB::statement("
            UPDATE hourly_contractors
            SET job_classification = CASE
                WHEN LOWER(TRIM(COALESCE(job_classification, ''))) IN ('academic', 'أكاديمي', 'اكاديمي') THEN 'academic'
                ELSE 'administrative'
            END
        ");
        DB::statement("ALTER TABLE hourly_contractors ALTER COLUMN job_classification SET DEFAULT 'administrative';");
        DB::statement('ALTER TABLE hourly_contractors ALTER COLUMN job_classification SET NOT NULL;');
        DB::statement("
            ALTER TABLE hourly_contractors
            ADD CONSTRAINT chk_hourly_contractors_job_classification
            CHECK (job_classification IN ('academic', 'administrative'));
        ");

        // 6. تحديث مشغّل ISA في PostgreSQL ليفرض Disjoint + Total ISA (سجل فرعي واحد فقط لكل موظف)
        DB::statement("
            CREATE OR REPLACE FUNCTION fn_enforce_total_isa_employee()
            RETURNS trigger AS \$\$
            DECLARE
                v_emp_id uuid;
                v_sub_count int := 0;
            BEGIN
                v_emp_id := CASE WHEN TG_OP = 'DELETE' THEN OLD.employee_id ELSE NEW.employee_id END;

                IF EXISTS (SELECT 1 FROM employees WHERE employee_id = v_emp_id) THEN
                    v_sub_count :=
                        (CASE WHEN EXISTS (SELECT 1 FROM academic_staff WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END) +
                        (CASE WHEN EXISTS (SELECT 1 FROM administrative_staff WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END) +
                        (CASE WHEN EXISTS (SELECT 1 FROM hourly_contractors WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END);

                    IF v_sub_count = 0 THEN
                        RAISE EXCEPTION 'Total ISA violation: employee (%) must belong to one subtype (academic_staff, administrative_staff, or hourly_contractors).', v_emp_id;
                    ELSIF v_sub_count > 1 THEN
                        RAISE EXCEPTION 'Disjoint ISA violation: employee (%) cannot belong to multiple subtype tables simultaneously; record one primary category and document dual roles in notes.', v_emp_id;
                    END IF;
                END IF;

                RETURN NULL;
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        foreach (['academic_staff', 'administrative_staff', 'hourly_contractors'] as $subTable) {
            DB::statement("DROP TRIGGER IF EXISTS trg_{$subTable}_total_isa ON {$subTable};");
            DB::statement("
                CREATE CONSTRAINT TRIGGER trg_{$subTable}_total_isa
                AFTER INSERT OR DELETE ON {$subTable}
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION fn_enforce_total_isa_employee();
            ");
        }

        // 7. تحديث الـ View المركزية لتعكس الفئتين وتصنيف المتعاقدين بدقة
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
                    WHEN acs.employee_id IS NOT NULL THEN 'أكاديمي'
                    WHEN adm.employee_id IS NOT NULL THEN 'إداري'
                    WHEN hrc.employee_id IS NOT NULL AND hrc.job_classification = 'academic' THEN 'متعاقد أكاديمي'
                    WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد إداري'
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
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_active_unit_manager;');
        DB::statement('ALTER TABLE hourly_contractors DROP CONSTRAINT IF EXISTS chk_hourly_contractors_job_classification;');
        DB::statement('ALTER TABLE hourly_contractors ALTER COLUMN job_classification DROP NOT NULL;');
        DB::statement('ALTER TABLE hourly_contractors ALTER COLUMN job_classification DROP DEFAULT;');

        if (Schema::hasColumn('app_users', 'is_unit_manager')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->dropColumn('is_unit_manager');
            });
        }

        if (Schema::hasColumn('unit_types', 'is_scope_enabled')) {
            Schema::table('unit_types', function (Blueprint $table) {
                $table->dropColumn('is_scope_enabled');
            });
        }
    }
};
