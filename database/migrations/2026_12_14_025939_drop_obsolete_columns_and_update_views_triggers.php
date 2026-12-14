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
        // 1. جعل change_requests.employee_id قابلاً للقيم الفارغة (لدعم إنشاء الموظف المؤجل)
        DB::statement('ALTER TABLE public.change_requests ALTER COLUMN employee_id DROP NOT NULL');

        // نسخ أي سبب رفض من change_requests.rejection_reason إلى notes بآخر موافقة مرفوضة أو notes الطلب
        if (Schema::hasColumn('change_requests', 'rejection_reason')) {
            DB::statement(<<<'SQL'
                UPDATE public.change_request_approvals cra
                SET notes = CASE
                    WHEN COALESCE(cra.notes, '') = '' THEN cr.rejection_reason
                    ELSE cra.notes
                END
                FROM public.change_requests cr
                WHERE cra.request_id = cr.request_id
                  AND cra.action = 'rejected'
                  AND COALESCE(cr.rejection_reason, '') <> ''
            SQL);

            DB::statement(<<<'SQL'
                UPDATE public.change_requests
                SET notes = rejection_reason
                WHERE COALESCE(rejection_reason, '') <> ''
                  AND COALESCE(notes, '') = ''
            SQL);
        }

        // 2. إسقاط المشغّل والفهارس والـ Views المعتمدة على الأعمدة المراد حذفها
        DB::unprepared('DROP TRIGGER IF EXISTS trg_sync_employee_active_status ON public.employment_records');
        DB::unprepared('DROP FUNCTION IF EXISTS public.fn_trg_sync_employee_active_status()');

        DB::unprepared('DROP VIEW IF EXISTS public.v_employee_current_primary_employment');
        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_employees');
        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_qualifications');
        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_contracts');
        DB::unprepared('DROP VIEW IF EXISTS public.v_ai_units');

        // تحديث دالة التحقق من المؤهلات لإزالة فحص award_date
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_validate_employee_qualification()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_lvl RECORD;
                v_prereq_name TEXT;
                v_dob DATE;
                v_age INT;
                v_conflict_lvl TEXT;
            BEGIN
                SELECT qualification_level_id, level_name_ar, level_order, prerequisite_level_id, min_graduation_age
                INTO v_lvl
                FROM qualification_levels
                WHERE qualification_level_id = NEW.qualification_level_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                SELECT date_of_birth INTO v_dob FROM employees WHERE employee_id = NEW.employee_id;
                IF v_dob IS NOT NULL AND NEW.graduation_date IS NOT NULL THEN
                    v_age := EXTRACT(YEAR FROM age(NEW.graduation_date, v_dob))::int;
                    IF v_age < COALESCE(v_lvl.min_graduation_age, 15) THEN
                        RAISE EXCEPTION 'عمر الموظف عند التخرج (% سنة) أقل من الحد الأدنى المسموح لمستوى (%).', v_age, v_lvl.level_name_ar;
                    END IF;
                END IF;

                IF v_lvl.prerequisite_level_id IS NOT NULL THEN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM employee_qualifications eq
                        JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                        JOIN qualification_levels pre ON pre.qualification_level_id = v_lvl.prerequisite_level_id
                        WHERE eq.employee_id = NEW.employee_id
                          AND eq.qualification_id <> NEW.qualification_id
                          AND ql.level_order >= pre.level_order
                          AND ql.level_order < v_lvl.level_order
                    ) THEN
                        SELECT level_name_ar INTO v_prereq_name FROM qualification_levels WHERE qualification_level_id = v_lvl.prerequisite_level_id;
                        RAISE EXCEPTION 'لا يمكن منح مؤهل (%) قبل تسجيل المؤهل المتطلب له (% على الأقل).', v_lvl.level_name_ar, v_prereq_name;
                    END IF;
                END IF;

                IF NEW.graduation_date IS NOT NULL THEN
                    SELECT ql.level_name_ar INTO v_conflict_lvl
                    FROM employee_qualifications eq
                    JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                    WHERE eq.employee_id = NEW.employee_id
                      AND eq.qualification_id <> NEW.qualification_id
                      AND eq.graduation_date IS NOT NULL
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
            $function$;
        SQL);

        // تحديث دالة التحقق من كشف الراتب لتقرأ es.is_active_status و end_date IS NULL
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_validate_payroll_record()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_is_active_pay BOOLEAN;
                v_emp_allows_pay BOOLEAN;
                v_emp_status_name TEXT;
                v_admin_grade_id UUID;
            BEGIN
                IF NEW.payroll_status_id IS NOT NULL THEN
                    SELECT is_active_disbursement INTO v_is_active_pay
                    FROM payroll_statuses WHERE payroll_status_id = NEW.payroll_status_id;

                    IF v_is_active_pay = TRUE THEN
                        SELECT es.is_active_status, es.status_name_ar
                        INTO v_emp_allows_pay, v_emp_status_name
                        FROM employment_records er
                        JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id
                        WHERE er.employee_id = NEW.employee_id
                          AND er.is_primary = TRUE
                          AND er.end_date IS NULL
                        LIMIT 1;

                        IF v_emp_allows_pay = FALSE THEN
                            RAISE EXCEPTION 'لا يمكن تسجيل صرف راتب مستمر لموظف حالته الوظيفية (%).', v_emp_status_name;
                        END IF;
                    END IF;
                END IF;

                IF NEW.job_grade_id IS NOT NULL THEN
                    SELECT job_grade_id INTO v_admin_grade_id
                    FROM administrative_grade_histories
                    WHERE employee_id = NEW.employee_id AND end_date IS NULL
                    LIMIT 1;

                    IF v_admin_grade_id IS NOT NULL AND v_admin_grade_id <> NEW.job_grade_id THEN
                        RAISE EXCEPTION 'درجة كشف الراتب لا تطابق الدرجة الإدارية الحالية للموظف.';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $function$;
        SQL);

        // 3. حذف الأعمدة من جدول employees
        DB::statement('DROP INDEX IF EXISTS public.employees_approval_status_index');
        DB::statement('DROP INDEX IF EXISTS public.ix_employees_active_record');
        $empDrop = array_values(array_filter(
            ['approval_status', 'is_active_record'],
            static fn (string $c): bool => Schema::hasColumn('employees', $c)
        ));
        if ($empDrop !== []) {
            Schema::table('employees', function (Blueprint $table) use ($empDrop): void {
                $table->dropColumn($empDrop);
            });
        }

        // 4. حذف الأعمدة من جدول employee_qualifications
        DB::statement('DROP INDEX IF EXISTS public.ix_emp_qual_highest_grad');
        DB::statement('ALTER TABLE public.employee_qualifications DROP CONSTRAINT IF EXISTS employee_qualifications_country_id_foreign');
        $qualDrop = array_values(array_filter(
            ['degree_title', 'study_mode', 'award_date', 'is_highest_qualification', 'verification_status', 'country_id'],
            static fn (string $c): bool => Schema::hasColumn('employee_qualifications', $c)
        ));
        if ($qualDrop !== []) {
            Schema::table('employee_qualifications', function (Blueprint $table) use ($qualDrop): void {
                $table->dropColumn($qualDrop);
            });
        }

        // 5. حذف الأعمدة والفهارس من document_versions
        DB::statement('DROP INDEX IF EXISTS public.uq_doc_ver_single_current');
        DB::statement('DROP INDEX IF EXISTS public.uq_doc_one_current_version');
        DB::statement('DROP INDEX IF EXISTS public.ix_doc_ver_doc_current');
        $docVerDrop = array_values(array_filter(
            ['mime_type', 'file_size_bytes', 'is_current'],
            static fn (string $c): bool => Schema::hasColumn('document_versions', $c)
        ));
        if ($docVerDrop !== []) {
            Schema::table('document_versions', function (Blueprint $table) use ($docVerDrop): void {
                $table->dropColumn($docVerDrop);
            });
        }

        // 6. حذف الأعمدة والفهرس من change_requests و change_request_approvals
        DB::statement('DROP INDEX IF EXISTS public.ix_change_requests_type_auth');
        $crDrop = array_values(array_filter(
            ['change_category', 'competent_authority', 'request_channel', 'resolved_at', 'rejection_reason'],
            static fn (string $c): bool => Schema::hasColumn('change_requests', $c)
        ));
        if ($crDrop !== []) {
            Schema::table('change_requests', function (Blueprint $table) use ($crDrop): void {
                $table->dropColumn($crDrop);
            });
        }
        if (Schema::hasColumn('change_request_approvals', 'digital_signature')) {
            Schema::table('change_request_approvals', function (Blueprint $table): void {
                $table->dropColumn('digital_signature');
            });
        }

        // 7. مشطوبات الجولات السابقة
        if (Schema::hasColumn('academic_staff', 'is_department_head')) {
            Schema::table('academic_staff', function (Blueprint $table): void {
                $table->dropColumn('is_department_head');
            });
        }
        if (Schema::hasColumn('administrative_staff', 'contract_type')) {
            Schema::table('administrative_staff', function (Blueprint $table): void {
                $table->dropColumn('contract_type');
            });
        }
        $contractDrop = array_values(array_filter(
            ['wage_system', 'approved_wage'],
            static fn (string $c): bool => Schema::hasColumn('contractor_contracts', $c)
        ));
        if ($contractDrop !== []) {
            Schema::table('contractor_contracts', function (Blueprint $table) use ($contractDrop): void {
                $table->dropColumn($contractDrop);
            });
        }
        if (Schema::hasColumn('employment_statuses', 'allows_active_payroll')) {
            Schema::table('employment_statuses', function (Blueprint $table): void {
                $table->dropColumn('allows_active_payroll');
            });
        }

        // 8. إعادة بناء كافة الـ Views باستخدام المشتقات الحديثة دون أي أعمدة محذوفة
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

            CREATE OR REPLACE VIEW public.v_ai_qualifications AS
            SELECT
                eq.qualification_id,
                eq.employee_id,
                e.full_name_ar,
                e.employee_number,
                ql.level_name_ar AS qualification_level,
                sp.specialization_name_ar,
                u.university_name_ar,
                c.country_name_ar,
                eq.graduation_date,
                eq.grade_or_gpa,
                (ql.level_order = MAX(ql.level_order) OVER (PARTITION BY eq.employee_id)) AS is_highest_qualification
            FROM public.employee_qualifications eq
            JOIN public.employees e ON e.employee_id = eq.employee_id
            JOIN LATERAL (
                SELECT er.employment_status_id
                FROM public.employment_records er
                WHERE er.employee_id = e.employee_id AND er.end_date IS NULL
                ORDER BY er.is_primary DESC, er.start_date DESC
                LIMIT 1
            ) cur_emp ON TRUE
            JOIN public.employment_statuses es ON es.employment_status_id = cur_emp.employment_status_id AND es.is_active_status = TRUE
            LEFT JOIN public.qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
            LEFT JOIN public.specializations sp ON sp.specialization_id = eq.specialization_id
            LEFT JOIN public.universities u ON u.university_id = eq.university_id
            LEFT JOIN public.countries c ON c.country_id = u.country_id;

            CREATE OR REPLACE VIEW public.v_ai_contracts AS
            SELECT
                cc.contract_id,
                cc.employee_id,
                e.full_name_ar,
                e.employee_number,
                hc.job_classification,
                cc.contract_number,
                cc.weekly_hours,
                cc.contract_start_date,
                cc.contract_end_date,
                hc.first_contract_date
            FROM public.contractor_contracts cc
            JOIN public.employees e ON e.employee_id = cc.employee_id
            JOIN LATERAL (
                SELECT er.employment_status_id
                FROM public.employment_records er
                WHERE er.employee_id = e.employee_id AND er.end_date IS NULL
                ORDER BY er.is_primary DESC, er.start_date DESC
                LIMIT 1
            ) cur_emp ON TRUE
            JOIN public.employment_statuses es ON es.employment_status_id = cur_emp.employment_status_id AND es.is_active_status = TRUE
            LEFT JOIN public.hourly_contractors hc ON hc.employee_id = cc.employee_id;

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
    }

    public function down(): void
    {
        // لا حاجة لإرجاع الأعمدة المتقادمة إلا في الترحيل الكامل
        DB::statement('ALTER TABLE public.change_requests ALTER COLUMN employee_id SET NOT NULL');
    }
};
