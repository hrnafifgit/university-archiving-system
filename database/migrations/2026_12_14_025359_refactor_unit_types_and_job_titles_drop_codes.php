<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('job_titles', 'allowed_unit_type_ids')) {
            Schema::table('job_titles', function (Blueprint $table): void {
                $table->jsonb('allowed_unit_type_ids')->nullable()->after('allowed_unit_type_codes');
            });
        }

        // ترحيل allowed_unit_type_codes إلى allowed_unit_type_ids اعتماداً على unit_types.type_code قبل حذفه
        if (Schema::hasColumn('job_titles', 'allowed_unit_type_codes') && Schema::hasColumn('unit_types', 'type_code')) {
            DB::statement(<<<'SQL'
                UPDATE public.job_titles jt
                SET allowed_unit_type_ids = mapped.ids
                FROM (
                    SELECT
                        j.job_title_id,
                        COALESCE(jsonb_agg(DISTINCT ut.unit_type_id ORDER BY ut.unit_type_id) FILTER (WHERE ut.unit_type_id IS NOT NULL), '[]'::jsonb) AS ids
                    FROM public.job_titles j
                    CROSS JOIN LATERAL jsonb_array_elements_text(
                        CASE
                            WHEN j.allowed_unit_type_codes IS NOT NULL AND jsonb_typeof(j.allowed_unit_type_codes) = 'array'
                            THEN j.allowed_unit_type_codes
                            ELSE '[]'::jsonb
                        END
                    ) AS raw_code(code_text)
                    LEFT JOIN public.unit_types ut
                        ON LOWER(ut.type_code) = CASE WHEN LOWER(raw_code.code_text) = 'college' THEN 'faculty' ELSE LOWER(raw_code.code_text) END
                    GROUP BY j.job_title_id
                ) mapped
                WHERE jt.job_title_id = mapped.job_title_id
                  AND jt.allowed_unit_type_codes IS NOT NULL
            SQL);
        }

        // تحديث مشغلات المناصب القيادية لاستخدام unit_type_id و allowed_unit_type_ids
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_validate_leadership_employment()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_title RECORD;
                v_unit RECORD;
                v_conflict_name TEXT;
            BEGIN
                IF NEW.job_title_id IS NULL OR NEW.is_primary = FALSE OR NEW.end_date IS NOT NULL THEN
                    RETURN NEW;
                END IF;

                SELECT title_name_ar, is_unique_per_unit, allowed_unit_type_ids
                INTO v_title
                FROM job_titles
                WHERE job_title_id = NEW.job_title_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                SELECT eou.organizational_unit_id, ou.unit_name_ar, ou.unit_type_id
                INTO v_unit
                FROM employee_organizational_units eou
                JOIN organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
                WHERE eou.employee_id = NEW.employee_id
                  AND eou.is_primary_unit = TRUE
                  AND eou.end_date IS NULL
                LIMIT 1;

                IF v_unit.organizational_unit_id IS NULL THEN
                    RETURN NEW;
                END IF;

                IF v_title.allowed_unit_type_ids IS NOT NULL
                   AND jsonb_typeof(v_title.allowed_unit_type_ids) = 'array'
                   AND jsonb_array_length(v_title.allowed_unit_type_ids) > 0
                   AND v_unit.unit_type_id IS NOT NULL
                   AND NOT (v_title.allowed_unit_type_ids @> to_jsonb(v_unit.unit_type_id)) THEN
                    RAISE EXCEPTION 'المسمى الوظيفي (%) لا يتوافق مع مستوى الوحدة التنظيمية (%).', v_title.title_name_ar, v_unit.unit_name_ar;
                END IF;

                IF v_title.is_unique_per_unit = TRUE THEN
                    SELECT e.full_name_ar INTO v_conflict_name
                    FROM employment_records er
                    JOIN employees e ON e.employee_id = er.employee_id
                    JOIN employee_organizational_units eou ON eou.employee_id = er.employee_id
                    WHERE er.job_title_id = NEW.job_title_id
                      AND er.is_primary = TRUE
                      AND er.end_date IS NULL
                      AND er.employee_id <> NEW.employee_id
                      AND eou.organizational_unit_id = v_unit.organizational_unit_id
                      AND eou.is_primary_unit = TRUE
                      AND eou.end_date IS NULL
                    LIMIT 1;

                    IF v_conflict_name IS NOT NULL THEN
                        RAISE EXCEPTION 'يوجد حالياً شاغل نشط لمنصب (%) في (%) وهو (%)؛ يرجى إنهاء تكليفه أولاً.',
                            v_title.title_name_ar, v_unit.unit_name_ar, v_conflict_name;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $function$;

            CREATE OR REPLACE FUNCTION public.fn_trg_validate_leadership_unit()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_emp_rec RECORD;
                v_title RECORD;
                v_unit RECORD;
                v_conflict_name TEXT;
            BEGIN
                IF NEW.is_primary_unit = FALSE OR NEW.end_date IS NOT NULL THEN
                    RETURN NEW;
                END IF;

                SELECT er.job_title_id INTO v_emp_rec
                FROM employment_records er
                WHERE er.employee_id = NEW.employee_id
                  AND er.is_primary = TRUE
                  AND er.end_date IS NULL
                LIMIT 1;

                IF v_emp_rec.job_title_id IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT title_name_ar, is_unique_per_unit, allowed_unit_type_ids
                INTO v_title
                FROM job_titles
                WHERE job_title_id = v_emp_rec.job_title_id;

                SELECT ou.unit_name_ar, ou.unit_type_id
                INTO v_unit
                FROM organizational_units ou
                WHERE ou.organizational_unit_id = NEW.organizational_unit_id;

                IF v_title.allowed_unit_type_ids IS NOT NULL
                   AND jsonb_typeof(v_title.allowed_unit_type_ids) = 'array'
                   AND jsonb_array_length(v_title.allowed_unit_type_ids) > 0
                   AND v_unit.unit_type_id IS NOT NULL
                   AND NOT (v_title.allowed_unit_type_ids @> to_jsonb(v_unit.unit_type_id)) THEN
                    RAISE EXCEPTION 'لا يمكن نقل شاغل منصب (%) إلى وحدة (%) غير متوافقة.', v_title.title_name_ar, v_unit.unit_name_ar;
                END IF;

                IF v_title.is_unique_per_unit = TRUE THEN
                    SELECT e.full_name_ar INTO v_conflict_name
                    FROM employment_records er
                    JOIN employees e ON e.employee_id = er.employee_id
                    JOIN employee_organizational_units eou ON eou.employee_id = er.employee_id
                    WHERE er.job_title_id = v_emp_rec.job_title_id
                      AND er.is_primary = TRUE
                      AND er.end_date IS NULL
                      AND er.employee_id <> NEW.employee_id
                      AND eou.organizational_unit_id = NEW.organizational_unit_id
                      AND eou.is_primary_unit = TRUE
                      AND eou.end_date IS NULL
                    LIMIT 1;

                    IF v_conflict_name IS NOT NULL THEN
                        RAISE EXCEPTION 'يوجد حالياً شاغل نشط لمنصب (%) في (%) وهو (%).',
                            v_title.title_name_ar, v_unit.unit_name_ar, v_conflict_name;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $function$;
        SQL);

        // تحديث الـ Views المعتمدة على type_code و unit_code قبل إسقاط الأعمدة
        DB::unprepared('DROP VIEW IF EXISTS public.v_employee_current_primary_employment');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW public.v_employee_current_primary_employment AS
            SELECT
                e.employee_id,
                e.employee_number,
                e.full_name_ar,
                COALESCE(es.is_active_status, FALSE) AS is_active_record,
                er.employment_record_id,
                er.start_date AS employment_start_date,
                eou.organizational_unit_id,
                ou.unit_name_ar,
                ut.type_name_ar AS unit_type,
                es.status_name_ar,
                jp.position_name_ar,
                ar.rank_name_ar,
                jt.title_name_ar,
                jg.grade_name_ar,
                ps.status_name_ar AS payroll_status_name,
                CASE
                    WHEN acs.employee_id IS NOT NULL THEN 'أكاديمي'::text
                    WHEN adm.employee_id IS NOT NULL THEN 'إداري'::text
                    WHEN hrc.employee_id IS NOT NULL AND hrc.job_classification::text = 'academic'::text THEN 'متعاقد أكاديمي'::text
                    WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد إداري'::text
                    ELSE 'غير محدد'::text
                END AS computed_staff_type
            FROM public.employees e
            LEFT JOIN public.employee_organizational_units eou ON eou.employee_id = e.employee_id AND eou.is_primary_unit = TRUE AND eou.end_date IS NULL
            LEFT JOIN public.organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
            LEFT JOIN public.unit_types ut ON ut.unit_type_id = ou.unit_type_id
            LEFT JOIN public.employment_records er ON er.employee_id = e.employee_id AND er.is_primary = TRUE AND er.end_date IS NULL
            LEFT JOIN public.employment_statuses es ON es.employment_status_id = er.employment_status_id
            LEFT JOIN public.job_positions jp ON jp.job_position_id = er.job_position_id
            LEFT JOIN public.job_titles jt ON jt.job_title_id = er.job_title_id
            LEFT JOIN public.academic_staff acs ON acs.employee_id = e.employee_id
            LEFT JOIN public.academic_rank_histories arh ON arh.employee_id = acs.employee_id AND arh.end_date IS NULL
            LEFT JOIN public.academic_ranks ar ON ar.academic_rank_id = arh.academic_rank_id
            LEFT JOIN public.administrative_staff adm ON adm.employee_id = e.employee_id
            LEFT JOIN public.administrative_grade_histories agh ON agh.employee_id = adm.employee_id AND agh.end_date IS NULL
            LEFT JOIN public.job_grades jg ON jg.job_grade_id = agh.job_grade_id
            LEFT JOIN public.hourly_contractors hrc ON hrc.employee_id = e.employee_id
            LEFT JOIN LATERAL (
                SELECT pr.payroll_status_id
                FROM public.payroll_records pr
                WHERE pr.employee_id = e.employee_id
                ORDER BY pr.payroll_month DESC NULLS LAST, pr.created_at DESC
                LIMIT 1
            ) latest_pay ON TRUE
            LEFT JOIN public.payroll_statuses ps ON ps.payroll_status_id = latest_pay.payroll_status_id;
        SQL);

        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_employees');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW public.v_ai_employees AS
            SELECT
                e.employee_id,
                e.employee_number,
                e.full_name_ar,
                CASE
                    WHEN lower(COALESCE(e.gender, ''::character varying)::text) = ANY (ARRAY['f'::text, 'female'::text, 'أنثى'::text, 'انثى'::text]) THEN 'أنثى'::text
                    WHEN lower(COALESCE(e.gender, ''::character varying)::text) = ANY (ARRAY['m'::text, 'male'::text, 'ذكر'::text]) THEN 'ذكر'::text
                    ELSE 'غير محدد'::text
                END AS gender_ar,
                e.date_of_birth,
                CASE
                    WHEN e.date_of_birth IS NOT NULL THEN EXTRACT(year FROM age(CURRENT_DATE::timestamp with time zone, e.date_of_birth::timestamp with time zone))::integer
                    ELSE NULL::integer
                END AS age_years,
                e.first_appointment_date,
                CASE
                    WHEN ac.employee_id IS NOT NULL THEN 'academic'::text
                    WHEN ad.employee_id IS NOT NULL THEN 'administrative'::text
                    WHEN hc.employee_id IS NOT NULL THEN 'hourly'::text
                    ELSE 'other'::text
                END AS staff_category,
                CASE
                    WHEN ac.employee_id IS NOT NULL THEN 'أكاديمي'::text
                    WHEN ad.employee_id IS NOT NULL THEN 'إداري'::text
                    WHEN hc.employee_id IS NOT NULL THEN 'متعاقد بالساعات'::text
                    ELSE 'أخرى'::text
                END AS staff_category_ar,
                ou.organizational_unit_id AS unit_id,
                ou.unit_name_ar,
                ut.scope_level AS unit_scope_level,
                COALESCE(
                    CASE
                        WHEN ut.scope_level::text = 'department'::text THEN parent_ou.unit_name_ar
                        ELSE ou.unit_name_ar
                    END, ou.unit_name_ar
                ) AS faculty_or_branch_name_ar,
                aql.level_name_ar AS appointment_qualification,
                sp.specialization_name_ar AS exact_specialization,
                ar.rank_name_ar AS academic_rank,
                jg.grade_name_ar AS job_grade,
                es.status_name_ar AS employment_status,
                jt.title_name_ar AS job_title,
                jp.position_name_ar AS job_position,
                ar.rank_order AS academic_rank_order
            FROM public.employees e
            LEFT JOIN public.academic_staff ac ON ac.employee_id = e.employee_id
            LEFT JOIN public.administrative_staff ad ON ad.employee_id = e.employee_id
            LEFT JOIN public.hourly_contractors hc ON hc.employee_id = e.employee_id
            LEFT JOIN public.employee_organizational_units eou ON eou.employee_id = e.employee_id AND eou.is_primary_unit = TRUE AND eou.end_date IS NULL
            LEFT JOIN public.organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
            LEFT JOIN public.unit_types ut ON ut.unit_type_id = ou.unit_type_id
            LEFT JOIN public.organizational_units parent_ou ON parent_ou.organizational_unit_id = ou.parent_unit_id
            LEFT JOIN public.qualification_levels aql ON aql.qualification_level_id = e.appointment_qual_level_id
            LEFT JOIN public.specializations sp ON sp.specialization_id = e.exact_specialization_id
            LEFT JOIN public.academic_rank_histories arh ON arh.employee_id = e.employee_id AND arh.end_date IS NULL
            LEFT JOIN public.academic_ranks ar ON ar.academic_rank_id = arh.academic_rank_id
            LEFT JOIN public.administrative_grade_histories agh ON agh.employee_id = e.employee_id AND agh.end_date IS NULL
            LEFT JOIN public.job_grades jg ON jg.job_grade_id = agh.job_grade_id
            LEFT JOIN LATERAL (
                SELECT er.employment_status_id, er.job_title_id, er.job_position_id
                FROM public.employment_records er
                WHERE er.employee_id = e.employee_id AND er.end_date IS NULL
                ORDER BY er.is_primary DESC, er.start_date DESC
                LIMIT 1
            ) cur_emp ON TRUE
            LEFT JOIN public.employment_statuses es ON es.employment_status_id = cur_emp.employment_status_id
            LEFT JOIN public.job_titles jt ON jt.job_title_id = cur_emp.job_title_id
            LEFT JOIN public.job_positions jp ON jp.job_position_id = cur_emp.job_position_id
            WHERE COALESCE(es.is_active_status, FALSE) = TRUE;
        SQL);

        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_units');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW public.v_ai_units AS
            SELECT
                ou.organizational_unit_id,
                ou.unit_name_ar,
                ut.unit_type_id,
                ut.type_name_ar AS unit_type_ar,
                ut.scope_level,
                parent_ou.unit_name_ar AS parent_unit_name_ar,
                COUNT(DISTINCT eou.employee_id) AS active_employees_count
            FROM public.organizational_units ou
            LEFT JOIN public.unit_types ut ON ut.unit_type_id = ou.unit_type_id
            LEFT JOIN public.organizational_units parent_ou ON parent_ou.organizational_unit_id = ou.parent_unit_id
            LEFT JOIN public.employee_organizational_units eou ON eou.organizational_unit_id = ou.organizational_unit_id AND eou.is_primary_unit = TRUE AND eou.end_date IS NULL
            LEFT JOIN LATERAL (
                SELECT er.employment_status_id
                FROM public.employment_records er
                WHERE er.employee_id = eou.employee_id AND er.is_primary = TRUE AND er.end_date IS NULL
                LIMIT 1
            ) cur_emp ON TRUE
            LEFT JOIN public.employment_statuses es ON es.employment_status_id = cur_emp.employment_status_id
            WHERE ou.is_active = TRUE
              AND (eou.employee_id IS NULL OR COALESCE(es.is_active_status, FALSE) = TRUE)
            GROUP BY ou.organizational_unit_id, ou.unit_name_ar, ut.unit_type_id, ut.type_name_ar, ut.scope_level, parent_ou.unit_name_ar;
        SQL);

        // حذف الأعمدة والفهارس القديمة
        if (Schema::hasColumn('job_titles', 'allowed_unit_type_codes')) {
            Schema::table('job_titles', function (Blueprint $table): void {
                $table->dropColumn('allowed_unit_type_codes');
            });
        }

        if (Schema::hasColumn('organizational_units', 'unit_code')) {
            DB::statement('ALTER TABLE public.organizational_units DROP CONSTRAINT IF EXISTS organizational_units_unit_code_unique');
            DB::statement('DROP INDEX IF EXISTS public.organizational_units_unit_code_unique');
            Schema::table('organizational_units', function (Blueprint $table): void {
                $table->dropColumn('unit_code');
            });
        }

        if (Schema::hasColumn('unit_types', 'type_code')) {
            DB::statement('ALTER TABLE public.unit_types DROP CONSTRAINT IF EXISTS unit_types_type_code_unique');
            DB::statement('DROP INDEX IF EXISTS public.unit_types_type_code_unique');
            Schema::table('unit_types', function (Blueprint $table): void {
                $table->dropColumn('type_code');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('unit_types', 'type_code')) {
            Schema::table('unit_types', function (Blueprint $table): void {
                $table->string('type_code', 50)->nullable()->after('unit_type_id');
            });
        }

        if (! Schema::hasColumn('organizational_units', 'unit_code')) {
            Schema::table('organizational_units', function (Blueprint $table): void {
                $table->string('unit_code', 50)->nullable()->after('unit_type_id');
            });
        }

        if (! Schema::hasColumn('job_titles', 'allowed_unit_type_codes')) {
            Schema::table('job_titles', function (Blueprint $table): void {
                $table->jsonb('allowed_unit_type_codes')->nullable()->after('is_unique_per_unit');
            });
        }
    }
};
