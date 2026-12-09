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
            CREATE OR REPLACE FUNCTION fn_trg_prevent_org_unit_cycle()
            RETURNS TRIGGER AS $$
            DECLARE
                v_has_cycle BOOLEAN;
            BEGIN
                IF NEW.parent_unit_id IS NULL THEN
                    RETURN NEW;
                END IF;

                IF NEW.parent_unit_id = NEW.organizational_unit_id THEN
                    RAISE EXCEPTION 'لا يمكن جعل الوحدة التنظيمية أباً لنفسها.';
                END IF;

                WITH RECURSIVE ancestors AS (
                    SELECT organizational_unit_id, parent_unit_id
                    FROM organizational_units
                    WHERE organizational_unit_id = NEW.parent_unit_id
                    UNION ALL
                    SELECT ou.organizational_unit_id, ou.parent_unit_id
                    FROM organizational_units ou
                    JOIN ancestors a ON a.parent_unit_id = ou.organizational_unit_id
                )
                SELECT EXISTS (
                    SELECT 1 FROM ancestors WHERE organizational_unit_id = NEW.organizational_unit_id
                ) INTO v_has_cycle;

                IF v_has_cycle THEN
                    RAISE EXCEPTION 'لا يمكن ربط الوحدة التنظيمية بفرع تابع لها (تعارض حلقة دائرية في الشجرة).';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_prevent_org_unit_cycle ON organizational_units;
            CREATE TRIGGER trg_prevent_org_unit_cycle
            BEFORE INSERT OR UPDATE OF parent_unit_id ON organizational_units
            FOR EACH ROW EXECUTE FUNCTION fn_trg_prevent_org_unit_cycle();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_prevent_org_unit_cycle ON organizational_units;
            DROP FUNCTION IF EXISTS fn_trg_prevent_org_unit_cycle();
        SQL);
    }
};
