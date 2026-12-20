<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER VIEW public.v_ai_employees RENAME TO v_ai_employees_before_active_filter');
        DB::statement('ALTER VIEW public.v_ai_units RENAME TO v_ai_units_before_active_filter');
        DB::statement('ALTER VIEW public.v_ai_qualifications RENAME TO v_ai_qualifications_before_active_filter');
        DB::statement('ALTER VIEW public.v_ai_decisions RENAME TO v_ai_decisions_before_active_filter');
        DB::statement('ALTER VIEW public.v_ai_contracts RENAME TO v_ai_contracts_before_active_filter');
        DB::statement('ALTER VIEW public.v_employee_current_primary_employment RENAME TO v_employee_current_primary_employment_before_active_filter');
        DB::statement('ALTER VIEW public.v_most_active_employees RENAME TO v_most_active_employees_before_active_filter');

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_ai_employees AS
            SELECT source.*
            FROM public.v_ai_employees_before_active_filter source
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            WHERE (
                source.unit_id IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM public.organizational_units unit
                    WHERE unit.organizational_unit_id = source.unit_id
                        AND unit.is_active = TRUE
                )
            )
                AND (
                    source.appointment_qualification IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM public.qualification_levels level
                        WHERE level.qualification_level_id = employee.appointment_qual_level_id
                            AND level.is_active = TRUE
                    )
                )
                AND (
                    source.academic_rank IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM public.academic_rank_histories history
                        JOIN public.academic_ranks rank
                            ON rank.academic_rank_id = history.academic_rank_id
                            AND rank.is_active = TRUE
                        WHERE history.employee_id = employee.employee_id
                            AND rank.rank_name_ar = source.academic_rank
                    )
                )
                AND (
                    source.job_grade IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM public.administrative_grade_histories history
                        JOIN public.job_grades grade
                            ON grade.job_grade_id = history.job_grade_id
                            AND grade.is_active = TRUE
                        WHERE history.employee_id = employee.employee_id
                            AND grade.grade_name_ar = source.job_grade
                    )
                )
                AND (
                    source.employment_status IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM public.employment_records record
                        JOIN public.employment_statuses status
                            ON status.employment_status_id = record.employment_status_id
                            AND status.is_active = TRUE
                        WHERE record.employee_id = employee.employee_id
                            AND status.status_name_ar = source.employment_status
                    )
                )
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_ai_units AS
            SELECT
                unit.organizational_unit_id,
                unit.unit_name_ar,
                unit_type.unit_type_id,
                unit_type.type_name_ar AS unit_type_ar,
                unit_type.scope_level,
                parent.unit_name_ar AS parent_unit_name_ar,
                COUNT(DISTINCT employee.employee_id) AS active_employees_count
            FROM public.organizational_units unit
            LEFT JOIN public.unit_types unit_type ON unit_type.unit_type_id = unit.unit_type_id
            LEFT JOIN public.organizational_units parent
                ON parent.organizational_unit_id = unit.parent_unit_id
                AND parent.is_active = TRUE
            LEFT JOIN public.v_ai_employees employee
                ON employee.unit_id = unit.organizational_unit_id
            WHERE unit.is_active = TRUE
            GROUP BY
                unit.organizational_unit_id,
                unit.unit_name_ar,
                unit_type.unit_type_id,
                unit_type.type_name_ar,
                unit_type.scope_level,
                parent.unit_name_ar
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_ai_qualifications AS
            SELECT source.*
            FROM public.v_ai_qualifications_before_active_filter source
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            JOIN public.employee_qualifications qualification
                ON qualification.qualification_id = source.qualification_id
            JOIN public.qualification_levels level
                ON level.qualification_level_id = qualification.qualification_level_id
                AND level.is_active = TRUE
            WHERE source.country_name_ar IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM public.employee_qualifications country_qualification
                    JOIN public.universities university
                        ON university.university_id = country_qualification.university_id
                    JOIN public.countries country
                        ON country.country_id = university.country_id
                        AND country.is_active = TRUE
                    WHERE country_qualification.qualification_id = source.qualification_id
                        AND country.country_name_ar = source.country_name_ar
                )
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_ai_decisions AS
            SELECT source.*
            FROM public.v_ai_decisions_before_active_filter source
            JOIN public.employee_decisions decision
                ON decision.decision_id = source.decision_id
                AND decision.is_active = TRUE
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_ai_contracts AS
            SELECT source.*
            FROM public.v_ai_contracts_before_active_filter source
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_employee_current_primary_employment AS
            SELECT source.*
            FROM public.v_employee_current_primary_employment_before_active_filter source
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            WHERE (
                source.organizational_unit_id IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM public.organizational_units unit
                    WHERE unit.organizational_unit_id = source.organizational_unit_id
                        AND unit.is_active = TRUE
                )
            )
                AND (
                    source.status_name_ar IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM public.employment_statuses status
                        JOIN public.employment_records record
                            ON record.employment_status_id = status.employment_status_id
                        WHERE record.employee_id = source.employee_id
                            AND status.status_name_ar = source.status_name_ar
                            AND status.is_active = TRUE
                    )
                )
            SQL);

        DB::statement(<<<'SQL'
            CREATE VIEW public.v_most_active_employees AS
            SELECT source.*
            FROM public.v_most_active_employees_before_active_filter source
            JOIN public.app_users app_user
                ON app_user.user_id = source.user_id
                AND app_user.is_active = TRUE
            JOIN public.employees employee
                ON employee.employee_id = source.employee_id
                AND employee.is_active = TRUE
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW public.v_most_active_employees');
        DB::statement('DROP VIEW public.v_employee_current_primary_employment');
        DB::statement('ALTER VIEW public.v_employee_current_primary_employment_before_active_filter RENAME TO v_employee_current_primary_employment');
        DB::statement('DROP VIEW public.v_ai_contracts');
        DB::statement('ALTER VIEW public.v_ai_contracts_before_active_filter RENAME TO v_ai_contracts');
        DB::statement('DROP VIEW public.v_ai_decisions');
        DB::statement('ALTER VIEW public.v_ai_decisions_before_active_filter RENAME TO v_ai_decisions');
        DB::statement('DROP VIEW public.v_ai_qualifications');
        DB::statement('ALTER VIEW public.v_ai_qualifications_before_active_filter RENAME TO v_ai_qualifications');
        DB::statement('DROP VIEW public.v_ai_units');
        DB::statement('ALTER VIEW public.v_ai_units_before_active_filter RENAME TO v_ai_units');
        DB::statement('DROP VIEW public.v_ai_employees');
        DB::statement('ALTER VIEW public.v_ai_employees_before_active_filter RENAME TO v_ai_employees');
        DB::statement('ALTER VIEW public.v_most_active_employees_before_active_filter RENAME TO v_most_active_employees');
    }
};
