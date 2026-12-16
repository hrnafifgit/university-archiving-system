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

        // تنظيف أي سجلات وظيفية قديمة مرتبطة بمتعاقدين بالساعات قبل فرض القيود
        DB::unprepared(<<<'SQL'
            DELETE FROM public.employment_records er
            WHERE EXISTS (
                SELECT 1 FROM public.hourly_contractors hc WHERE hc.employee_id = er.employee_id
            );

            CREATE OR REPLACE FUNCTION public.fn_trg_forbid_employment_records_for_hourly()
            RETURNS TRIGGER AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM public.hourly_contractors WHERE employee_id = NEW.employee_id
                ) THEN
                    RAISE EXCEPTION 'المتعاقد بالساعات لا يمتلك سجلاً وظيفياً في جدول employment_records.';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_forbid_employment_records_for_hourly ON public.employment_records;
            CREATE TRIGGER trg_forbid_employment_records_for_hourly
            BEFORE INSERT OR UPDATE OF employee_id ON public.employment_records
            FOR EACH ROW EXECUTE FUNCTION public.fn_trg_forbid_employment_records_for_hourly();

            CREATE OR REPLACE FUNCTION public.fn_trg_forbid_hourly_with_open_employment()
            RETURNS TRIGGER AS $$
            BEGIN
                DELETE FROM public.employment_records WHERE employee_id = NEW.employee_id;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_forbid_hourly_with_open_employment ON public.hourly_contractors;
            CREATE TRIGGER trg_forbid_hourly_with_open_employment
            BEFORE INSERT OR UPDATE OF employee_id ON public.hourly_contractors
            FOR EACH ROW EXECUTE FUNCTION public.fn_trg_forbid_hourly_with_open_employment();

            CREATE OR REPLACE VIEW public.v_employee_current_primary_employment AS
            SELECT
                e.employee_id,
                e.employee_number,
                e.full_name_ar,
                CASE
                    WHEN hrc.employee_id IS NOT NULL THEN EXISTS (
                        SELECT 1
                        FROM public.contractor_contracts cc_act
                        WHERE cc_act.employee_id = e.employee_id
                          AND (cc_act.contract_start_date IS NULL OR cc_act.contract_start_date <= CURRENT_DATE)
                          AND (cc_act.contract_end_date IS NULL OR cc_act.contract_end_date >= CURRENT_DATE)
                    )
                    ELSE COALESCE(es.is_active_status, FALSE)
                END AS is_active_record,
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
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_forbid_employment_records_for_hourly ON public.employment_records;
            DROP FUNCTION IF EXISTS public.fn_trg_forbid_employment_records_for_hourly();
            DROP TRIGGER IF EXISTS trg_forbid_hourly_with_open_employment ON public.hourly_contractors;
            DROP FUNCTION IF EXISTS public.fn_trg_forbid_hourly_with_open_employment();
        SQL);
    }
};
