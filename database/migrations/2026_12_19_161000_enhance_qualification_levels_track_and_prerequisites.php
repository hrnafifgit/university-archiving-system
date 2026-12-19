<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('qualification_levels', 'applicable_track')) {
            DB::statement("ALTER TABLE public.qualification_levels ADD COLUMN applicable_track varchar(20) NOT NULL DEFAULT 'both'");
        }

        DB::statement(<<<'SQL'
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'chk_qual_level_applicable_track'
    ) THEN
        ALTER TABLE public.qualification_levels
            ADD CONSTRAINT chk_qual_level_applicable_track
            CHECK (applicable_track IN ('academic', 'administrative', 'both'));
    END IF;
END $$;
SQL);

        // تحديث المستويات الإدارية غير المتسلسلة (level_order = NULL, prerequisite_level_id = NULL)
        $adminUnorderedNames = [
            'بدون',
            'يقرأ ويكتب',
            'دبلوم بعد الإعدادية (قبل الثانوية)',
            'ثانوية عامة',
            'دبلوم بعد الثانوية',
        ];
        DB::table('qualification_levels')
            ->whereIn('level_name_ar', $adminUnorderedNames)
            ->update([
                'applicable_track' => 'administrative',
                'level_order' => null,
                'prerequisite_level_id' => null,
            ]);

        // تحديث المستويات المشتركة/الأكاديمية المتسلسلة تصاعدياً (الرقم الأكبر = المستوى الأعلى)
        $orderedDefs = [
            'بكالوريوس' => ['order' => 6, 'prereq' => null],
            'دبلوم عالي' => ['order' => 7, 'prereq' => 'بكالوريوس'],
            'ماجستير' => ['order' => 8, 'prereq' => 'بكالوريوس'],
            'دكتوراه' => ['order' => 9, 'prereq' => 'ماجستير'],
            'دكتوراه مهنية' => ['order' => 10, 'prereq' => 'ماجستير'],
            'بورد' => ['order' => 11, 'prereq' => 'ماجستير'],
        ];

        $idsByName = DB::table('qualification_levels')->pluck('qualification_level_id', 'level_name_ar');
        foreach ($orderedDefs as $name => $def) {
            if (! isset($idsByName[$name])) {
                continue;
            }
            $prereqId = $def['prereq'] !== null ? ($idsByName[$def['prereq']] ?? null) : null;
            DB::table('qualification_levels')
                ->where('qualification_level_id', $idsByName[$name])
                ->update([
                    'applicable_track' => 'both',
                    'level_order' => $def['order'],
                    'prerequisite_level_id' => $prereqId,
                ]);
        }

        // فهرس فريد جزئي على الترتيب للمستويات المرتبة فقط (يسمح بتعدد NULL للمستويات الإدارية غير المتسلسلة)
        DB::statement(<<<'SQL'
CREATE UNIQUE INDEX IF NOT EXISTS uq_qualification_levels_level_order_not_null
    ON public.qualification_levels (level_order)
    WHERE level_order IS NOT NULL;
SQL);

        // مشغّل حماية تسلسل المستويات المرجعية ومنع الحلقات الدائرية
        DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION public.fn_trg_validate_qualification_level_hierarchy()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_pre_order smallint;
    v_cur_id smallint;
    v_steps integer := 0;
    v_child_name text;
BEGIN
    IF NEW.prerequisite_level_id IS NOT NULL THEN
        IF NEW.level_order IS NULL THEN
            RAISE EXCEPTION 'لا يمكن تعيين مؤهل متطلب سابق لمستوى غير مرتب (level_order = NULL).';
        END IF;

        SELECT level_order INTO v_pre_order
        FROM public.qualification_levels
        WHERE qualification_level_id = NEW.prerequisite_level_id;

        IF v_pre_order IS NULL THEN
            RAISE EXCEPTION 'المؤهل المتطلب السابق يجب أن يكون ضمن المستويات ذات الترتيب التسلسلي.';
        END IF;

        IF v_pre_order >= NEW.level_order THEN
            RAISE EXCEPTION 'ترتيب المؤهل المتطلب السابق (%) يجب أن يكون أصغر من ترتيب المستوى الحالي (%).', v_pre_order, NEW.level_order;
        END IF;

        -- كشف أي حلقة دائرية في سلسلة المتطلبات
        v_cur_id := NEW.prerequisite_level_id;
        WHILE v_cur_id IS NOT NULL AND v_steps < 50 LOOP
            IF NEW.qualification_level_id IS NOT NULL AND v_cur_id = NEW.qualification_level_id THEN
                RAISE EXCEPTION 'توجد حلقة دائرية في سلسلة المؤهلات المتطلبة.';
            END IF;
            SELECT prerequisite_level_id INTO v_cur_id
            FROM public.qualification_levels
            WHERE qualification_level_id = v_cur_id;
            v_steps := v_steps + 1;
        END LOOP;
    END IF;

    IF TG_OP = 'UPDATE' AND OLD.level_order IS NOT NULL AND NEW.level_order IS NULL THEN
        SELECT level_name_ar INTO v_child_name
        FROM public.qualification_levels
        WHERE prerequisite_level_id = OLD.qualification_level_id
        LIMIT 1;
        IF v_child_name IS NOT NULL THEN
            RAISE EXCEPTION 'لا يمكن إلغاء ترتيب مستوى (%) لارتباط مستوى آخر به كمتطلب سابق (%).', OLD.level_name_ar, v_child_name;
        END IF;
    END IF;

    RETURN NEW;
END;
$$;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS trg_validate_qualification_level_hierarchy ON public.qualification_levels');
        DB::statement(<<<'SQL'
CREATE TRIGGER trg_validate_qualification_level_hierarchy
BEFORE INSERT OR UPDATE OF level_order, prerequisite_level_id ON public.qualification_levels
FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_qualification_level_hierarchy()
SQL);

        // تحديث مشغّل التحقق على مؤهلات الموظف: مرن (>=) للمرتب، بدون تسلسل لـ NULL، ومنع كسر متطلب مؤهل أعلى عند التعديل
        DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION public.fn_trg_validate_employee_qualification()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_lvl RECORD;
    v_old_lvl RECORD;
    v_prereq_name text;
    v_conflict_lvl text;
    v_dependent_name text;
BEGIN
    SELECT qualification_level_id, level_name_ar, level_order, prerequisite_level_id
    INTO v_lvl
    FROM public.qualification_levels
    WHERE qualification_level_id = NEW.qualification_level_id;

    IF NOT FOUND THEN
        RETURN NEW;
    END IF;

    -- التحقق المرن من المتطلب السابق فقط للمستويات المرتبة (level_order IS NOT NULL)
    IF v_lvl.level_order IS NOT NULL AND v_lvl.prerequisite_level_id IS NOT NULL THEN
        IF NOT EXISTS (
            SELECT 1
            FROM public.employee_qualifications eq
            JOIN public.qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
            JOIN public.qualification_levels pre ON pre.qualification_level_id = v_lvl.prerequisite_level_id
            WHERE eq.employee_id = NEW.employee_id
              AND eq.qualification_id <> NEW.qualification_id
              AND ql.level_order IS NOT NULL
              AND pre.level_order IS NOT NULL
              AND ql.level_order >= pre.level_order
              AND ql.level_order < v_lvl.level_order
        ) THEN
            SELECT level_name_ar INTO v_prereq_name
            FROM public.qualification_levels
            WHERE qualification_level_id = v_lvl.prerequisite_level_id;
            RAISE EXCEPTION 'لا يمكن منح مؤهل (%) قبل تسجيل المؤهل المتطلب له (% على الأقل).', v_lvl.level_name_ar, v_prereq_name;
        END IF;
    END IF;

    -- عند تعديل مستوى مؤهل قائم: منع التعديل إذا كان يكسر متطلب مؤهل أعلى لنفس الموظف
    IF TG_OP = 'UPDATE' AND OLD.qualification_level_id <> NEW.qualification_level_id THEN
        SELECT qualification_level_id, level_name_ar, level_order
        INTO v_old_lvl
        FROM public.qualification_levels
        WHERE qualification_level_id = OLD.qualification_level_id;

        IF v_old_lvl.level_order IS NOT NULL THEN
            SELECT dep_lvl.level_name_ar INTO v_dependent_name
            FROM public.employee_qualifications dep
            JOIN public.qualification_levels dep_lvl ON dep_lvl.qualification_level_id = dep.qualification_level_id
            JOIN public.qualification_levels pre ON pre.qualification_level_id = dep_lvl.prerequisite_level_id
            WHERE dep.employee_id = OLD.employee_id
              AND dep.qualification_id <> OLD.qualification_id
              AND dep_lvl.level_order IS NOT NULL
              AND pre.level_order IS NOT NULL
              AND v_old_lvl.level_order >= pre.level_order
              AND v_old_lvl.level_order < dep_lvl.level_order
              AND NOT EXISTS (
                  SELECT 1
                  FROM public.employee_qualifications alt
                  JOIN public.qualification_levels alt_lvl ON alt_lvl.qualification_level_id = alt.qualification_level_id
                  WHERE alt.employee_id = OLD.employee_id
                    AND alt.qualification_id <> OLD.qualification_id
                    AND alt.qualification_id <> dep.qualification_id
                    AND alt_lvl.level_order IS NOT NULL
                    AND alt_lvl.level_order >= pre.level_order
                    AND alt_lvl.level_order < dep_lvl.level_order
              )
              AND NOT (
                  v_lvl.level_order IS NOT NULL
                  AND v_lvl.level_order >= pre.level_order
                  AND v_lvl.level_order < dep_lvl.level_order
              )
            LIMIT 1;

            IF v_dependent_name IS NOT NULL THEN
                RAISE EXCEPTION 'لا يمكن تغيير مؤهل (%) لأن مؤهل (%) للموظف يعتمد عليه كمتطلب سابق.', v_old_lvl.level_name_ar, v_dependent_name;
            END IF;
        END IF;
    END IF;

    -- التحقق من التسلسل الزمني لتواريخ التخرج فقط بين المستويات المرتبة
    IF NEW.graduation_date IS NOT NULL AND v_lvl.level_order IS NOT NULL THEN
        SELECT ql.level_name_ar INTO v_conflict_lvl
        FROM public.employee_qualifications eq
        JOIN public.qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
        WHERE eq.employee_id = NEW.employee_id
          AND eq.qualification_id <> NEW.qualification_id
          AND eq.graduation_date IS NOT NULL
          AND ql.level_order IS NOT NULL
          AND (
              (ql.level_order < v_lvl.level_order AND NEW.graduation_date < eq.graduation_date)
              OR
              (ql.level_order > v_lvl.level_order AND NEW.graduation_date > eq.graduation_date)
          )
        LIMIT 1;

        IF v_conflict_lvl IS NOT NULL THEN
            RAISE EXCEPTION 'تاريخ التخرج لمؤهل (%) يتعارض زمنياً مع مؤهل (%) المسجل للموظف.', v_lvl.level_name_ar, v_conflict_lvl;
        END IF;
    END IF;

    RETURN NEW;
END;
$$;
SQL);

        // مشغّل منع حذف مؤهل سابق تعتمد عليه مؤهلات أعلى لنفس الموظف
        DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION public.fn_trg_prevent_delete_prerequisite_qualification()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_old_lvl RECORD;
    v_dependent_name text;
BEGIN
    SELECT qualification_level_id, level_name_ar, level_order
    INTO v_old_lvl
    FROM public.qualification_levels
    WHERE qualification_level_id = OLD.qualification_level_id;

    IF NOT FOUND OR v_old_lvl.level_order IS NULL THEN
        RETURN OLD;
    END IF;

    SELECT dep_lvl.level_name_ar INTO v_dependent_name
    FROM public.employee_qualifications dep
    JOIN public.qualification_levels dep_lvl ON dep_lvl.qualification_level_id = dep.qualification_level_id
    JOIN public.qualification_levels pre ON pre.qualification_level_id = dep_lvl.prerequisite_level_id
    WHERE dep.employee_id = OLD.employee_id
      AND dep.qualification_id <> OLD.qualification_id
      AND dep_lvl.level_order IS NOT NULL
      AND pre.level_order IS NOT NULL
      AND v_old_lvl.level_order >= pre.level_order
      AND v_old_lvl.level_order < dep_lvl.level_order
      AND NOT EXISTS (
          SELECT 1
          FROM public.employee_qualifications alt
          JOIN public.qualification_levels alt_lvl ON alt_lvl.qualification_level_id = alt.qualification_level_id
          WHERE alt.employee_id = OLD.employee_id
            AND alt.qualification_id <> OLD.qualification_id
            AND alt.qualification_id <> dep.qualification_id
            AND alt_lvl.level_order IS NOT NULL
            AND alt_lvl.level_order >= pre.level_order
            AND alt_lvl.level_order < dep_lvl.level_order
      )
    LIMIT 1;

    IF v_dependent_name IS NOT NULL THEN
        RAISE EXCEPTION 'لا يمكن حذف مؤهل (%) لوجود مؤهل أعلى يعتمد عليه (%).', v_old_lvl.level_name_ar, v_dependent_name;
    END IF;

    RETURN OLD;
END;
$$;
SQL);
        DB::statement('DROP TRIGGER IF EXISTS trg_prevent_delete_prerequisite_qualification ON public.employee_qualifications');
        DB::statement(<<<'SQL'
CREATE TRIGGER trg_prevent_delete_prerequisite_qualification
BEFORE DELETE ON public.employee_qualifications
FOR EACH ROW EXECUTE FUNCTION public.fn_trg_prevent_delete_prerequisite_qualification()
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS trg_prevent_delete_prerequisite_qualification ON public.employee_qualifications;');
        DB::statement('DROP FUNCTION IF EXISTS public.fn_trg_prevent_delete_prerequisite_qualification();');
        DB::statement('DROP TRIGGER IF EXISTS trg_validate_qualification_level_hierarchy ON public.qualification_levels;');
        DB::statement('DROP FUNCTION IF EXISTS public.fn_trg_validate_qualification_level_hierarchy();');
        DB::statement('DROP INDEX IF EXISTS uq_qualification_levels_level_order_not_null;');

        DB::table('qualification_levels')->update(['prerequisite_level_id' => null]);

        $restoreOrders = [
            'بدون' => 1,
            'يقرأ ويكتب' => 2,
            'دبلوم بعد الإعدادية (قبل الثانوية)' => 3,
            'ثانوية عامة' => 4,
            'دبلوم بعد الثانوية' => 5,
            'بكالوريوس' => 6,
            'دبلوم عالي' => 7,
            'ماجستير' => 8,
            'دكتوراه' => 9,
            'دكتوراه مهنية' => 10,
            'بورد' => 11,
        ];
        foreach ($restoreOrders as $name => $order) {
            DB::table('qualification_levels')->where('level_name_ar', $name)->update(['level_order' => $order]);
        }

        if (Schema::hasColumn('qualification_levels', 'applicable_track')) {
            DB::statement('ALTER TABLE public.qualification_levels DROP CONSTRAINT IF EXISTS chk_qual_level_applicable_track;');
            DB::statement('ALTER TABLE public.qualification_levels DROP COLUMN applicable_track;');
        }
    }
};
