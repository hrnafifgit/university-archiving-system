<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('audit_logs', 'action_result')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->string('action_result', 20)->default('success')->after('action_code');
            });

            DB::statement(<<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_constraint WHERE conname = 'chk_audit_logs_action_result'
                    ) THEN
                        ALTER TABLE public.audit_logs
                            ADD CONSTRAINT chk_audit_logs_action_result
                            CHECK (action_result IN ('success', 'failure', 'denied'));
                    END IF;
                END $$;
            SQL);
        }

        // تحديث دالة حماية سجل التدقيق لتشمل عمود action_result
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_uas_prevent_audit_log_mutation()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'سجل التدقيق محمي ضد الحذف (Append-Only Audit Log).';
                END IF;

                IF TG_OP = 'UPDATE' THEN
                    IF OLD.user_id IS NOT NULL
                       AND NEW.user_id IS NULL
                       AND NEW.audit_log_id IS NOT DISTINCT FROM OLD.audit_log_id
                       AND NEW.action_code IS NOT DISTINCT FROM OLD.action_code
                       AND NEW.action_result IS NOT DISTINCT FROM OLD.action_result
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
            $function$;
        SQL);

        DB::statement('CREATE INDEX IF NOT EXISTS ix_audit_user_occurred_at ON public.audit_logs (user_id, occurred_at DESC)');
        DB::statement('CREATE INDEX IF NOT EXISTS ix_audit_action_code ON public.audit_logs (action_code)');
        DB::statement('CREATE INDEX IF NOT EXISTS ix_audit_action_result ON public.audit_logs (action_result)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE VIEW public.v_most_active_employees AS
            SELECT
                u.user_id,
                u.username,
                e.employee_id,
                e.employee_number,
                COALESCE(e.full_name_ar, u.username) AS employee_name_ar,
                COUNT(al.audit_log_id) AS total_actions,
                COUNT(al.audit_log_id) FILTER (WHERE al.action_result = 'success') AS successful_actions,
                COUNT(al.audit_log_id) FILTER (WHERE al.action_result <> 'success') AS failed_actions,
                MAX(al.occurred_at) AS last_activity_at
            FROM public.app_users u
            INNER JOIN public.employees e ON e.employee_id = u.employee_id
            INNER JOIN public.audit_logs al ON al.user_id = u.user_id
            GROUP BY u.user_id, u.username, e.employee_id, e.employee_number, e.full_name_ar
            ORDER BY total_actions DESC, last_activity_at DESC;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS public.v_most_active_employees');
        DB::statement('DROP INDEX IF EXISTS public.ix_audit_user_occurred_at');
        DB::statement('DROP INDEX IF EXISTS public.ix_audit_action_result');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_uas_prevent_audit_log_mutation()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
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
            $function$;
        SQL);

        DB::statement('ALTER TABLE public.audit_logs DROP CONSTRAINT IF EXISTS chk_audit_logs_action_result');
        if (Schema::hasColumn('audit_logs', 'action_result')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                $table->dropColumn('action_result');
            });
        }
    }
};
