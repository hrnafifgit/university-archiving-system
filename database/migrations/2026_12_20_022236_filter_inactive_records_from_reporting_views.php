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

        DB::statement('ALTER VIEW public.v_employee_current_primary_employment RENAME TO v_employee_current_primary_employment_before_active_filter');
        DB::statement('ALTER VIEW public.v_most_active_employees RENAME TO v_most_active_employees_before_active_filter');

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
        DB::statement('ALTER VIEW public.v_most_active_employees_before_active_filter RENAME TO v_most_active_employees');
    }
};
