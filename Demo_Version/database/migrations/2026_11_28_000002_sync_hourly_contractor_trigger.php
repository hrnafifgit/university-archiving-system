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
            CREATE OR REPLACE FUNCTION fn_sync_hourly_contractor_to_contracts()
            RETURNS TRIGGER AS $$
            BEGIN
                IF NEW.contract_start_date IS NOT NULL THEN
                    IF EXISTS (
                        SELECT 1 FROM contractor_contracts
                        WHERE employee_id = NEW.employee_id
                          AND contract_start_date = NEW.contract_start_date
                    ) THEN
                        UPDATE contractor_contracts
                        SET contract_end_date = NEW.contract_end_date,
                            weekly_hours = NEW.weekly_hours,
                            updated_at = NOW()
                        WHERE employee_id = NEW.employee_id
                          AND contract_start_date = NEW.contract_start_date;
                    ELSE
                        INSERT INTO contractor_contracts (
                            contract_id, employee_id, wage_system, weekly_hours,
                            contract_start_date, contract_end_date, created_at, updated_at
                        ) VALUES (
                            gen_random_uuid(), NEW.employee_id, 'hourly', NEW.weekly_hours,
                            NEW.contract_start_date, NEW.contract_end_date, NOW(), NOW()
                        );
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_sync_hourly_contractor_to_contracts ON hourly_contractors;
            CREATE TRIGGER trg_sync_hourly_contractor_to_contracts
            AFTER INSERT OR UPDATE OF contract_start_date, contract_end_date, weekly_hours ON hourly_contractors
            FOR EACH ROW
            EXECUTE FUNCTION fn_sync_hourly_contractor_to_contracts();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_sync_hourly_contractor_to_contracts ON hourly_contractors;
            DROP FUNCTION IF EXISTS fn_sync_hourly_contractor_to_contracts();
        SQL);
    }
};
