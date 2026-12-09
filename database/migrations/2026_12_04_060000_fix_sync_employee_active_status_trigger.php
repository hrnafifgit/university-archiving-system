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
            CREATE OR REPLACE FUNCTION fn_trg_sync_employee_active_status()
            RETURNS TRIGGER AS $$
            DECLARE
                v_is_active BOOLEAN;
            BEGIN
                IF NEW.is_primary = TRUE AND NEW.end_date IS NULL AND NEW.employment_status_id IS NOT NULL THEN
                    SELECT is_active_status INTO v_is_active
                    FROM employment_statuses
                    WHERE employment_status_id = NEW.employment_status_id;

                    IF v_is_active IS NOT NULL THEN
                        UPDATE employees
                        SET is_active_record = v_is_active
                        WHERE employee_id = NEW.employee_id
                          AND COALESCE(approval_status, 'approved') NOT IN ('pending', 'rejected')
                          AND is_active_record IS DISTINCT FROM v_is_active;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_trg_sync_employee_active_status()
            RETURNS TRIGGER AS $$
            DECLARE
                v_is_active BOOLEAN;
            BEGIN
                IF NEW.is_primary = TRUE AND NEW.end_date IS NULL AND NEW.employment_status_id IS NOT NULL THEN
                    SELECT is_active_status INTO v_is_active
                    FROM employment_statuses
                    WHERE employment_status_id = NEW.employment_status_id;

                    IF v_is_active IS NOT NULL THEN
                        UPDATE employees
                        SET is_active_record = v_is_active
                        WHERE employee_id = NEW.employee_id
                          AND is_active_record IS DISTINCT FROM v_is_active;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }
};
