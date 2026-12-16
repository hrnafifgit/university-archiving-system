<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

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
            WHERE (
                (hc.employee_id IS NULL AND COALESCE(es.is_active_status, FALSE) = TRUE)
                OR (
                    hc.employee_id IS NOT NULL
                    AND EXISTS (
                        SELECT 1
                        FROM public.contractor_contracts cc_act
                        WHERE cc_act.employee_id = e.employee_id
                          AND (cc_act.contract_start_date IS NULL OR cc_act.contract_start_date <= CURRENT_DATE)
                          AND (cc_act.contract_end_date IS NULL OR cc_act.contract_end_date >= CURRENT_DATE)
                    )
                )
            );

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
            JOIN public.hourly_contractors hc ON hc.employee_id = cc.employee_id
            WHERE (cc.contract_start_date IS NULL OR cc.contract_start_date <= CURRENT_DATE)
              AND (cc.contract_end_date IS NULL OR cc.contract_end_date >= CURRENT_DATE);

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
            JOIN public.v_ai_employees active_e ON active_e.employee_id = e.employee_id
            LEFT JOIN public.qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
            LEFT JOIN public.specializations sp ON sp.specialization_id = eq.specialization_id
            LEFT JOIN public.universities u ON u.university_id = eq.university_id
            LEFT JOIN public.countries c ON c.country_id = u.country_id;

            CREATE OR REPLACE VIEW public.v_ai_units AS
            SELECT
                ou.organizational_unit_id,
                ou.unit_name_ar,
                ut.unit_type_id,
                ut.type_name_ar AS unit_type_ar,
                ut.scope_level,
                parent_ou.unit_name_ar AS parent_unit_name_ar,
                COUNT(DISTINCT ve.employee_id) AS active_employees_count
            FROM public.organizational_units ou
            LEFT JOIN public.unit_types ut ON ut.unit_type_id = ou.unit_type_id
            LEFT JOIN public.organizational_units parent_ou ON parent_ou.organizational_unit_id = ou.parent_unit_id
            LEFT JOIN public.v_ai_employees ve ON ve.unit_id = ou.organizational_unit_id
            WHERE ou.is_active = TRUE
            GROUP BY ou.organizational_unit_id, ou.unit_name_ar, ut.unit_type_id, ut.type_name_ar, ut.scope_level, parent_ou.unit_name_ar;
        SQL);
    }

    public function down(): void
    {
        // Views are kept compatible with the current schema.
    }
};
