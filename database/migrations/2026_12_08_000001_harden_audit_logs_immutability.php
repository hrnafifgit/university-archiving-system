<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * منع تعديل أو حذف سجلات التدقيق في PostgreSQL (Append-Only)، مع السماح فقط بتصفير user_id عند حذف مستخدم.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_uas_prevent_audit_log_mutation()
            RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'سجل التدقيق محمي ضد الحذف (Append-Only Audit Log).';
                END IF;

                IF TG_OP = 'UPDATE' THEN
                    IF OLD.user_id IS NOT NULL
                       AND NEW.user_id IS NULL
                       AND NEW.audit_log_id IS NOT DISTINCT FROM OLD.audit_log_id
                       AND NEW.action_code IS NOT DISTINCT FROM OLD.action_code
                       AND NEW.entity_name IS NOT DISTINCT FROM OLD.entity_name
                       AND NEW.entity_id IS NOT DISTINCT FROM OLD.entity_id
                       AND NEW.occurred_at IS NOT DISTINCT FROM OLD.occurred_at
                       AND NEW.ip_address IS NOT DISTINCT FROM OLD.ip_address
                       AND NEW.old_values IS NOT DISTINCT FROM OLD.old_values
                       AND NEW.new_values IS NOT DISTINCT FROM OLD.new_values THEN
                        RETURN NEW;
                    END IF;

                    RAISE EXCEPTION 'سجل التدقيق محمي ضد التعديل (Append-Only Audit Log).';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_uas_audit_logs_immutable ON audit_logs;
            CREATE TRIGGER trg_uas_audit_logs_immutable
            BEFORE UPDATE OR DELETE ON audit_logs
            FOR EACH ROW
            EXECUTE FUNCTION fn_uas_prevent_audit_log_mutation();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_uas_audit_logs_immutable ON audit_logs;
            DROP FUNCTION IF EXISTS fn_uas_prevent_audit_log_mutation();
        SQL);
    }
};
