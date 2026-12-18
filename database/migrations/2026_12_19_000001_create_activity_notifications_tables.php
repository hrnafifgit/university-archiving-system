<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.activity_notifications (
    notification_id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tab varchar(40) NOT NULL,
    action_code varchar(60) NOT NULL,
    title varchar(180) NOT NULL,
    summary varchar(320) NOT NULL,
    target_url varchar(255) NULL,
    actor_user_id uuid NULL REFERENCES public.app_users(user_id) ON DELETE SET NULL,
    unit_id uuid NULL REFERENCES public.organizational_units(organizational_unit_id) ON DELETE SET NULL,
    staff_type varchar(30) NULL,
    required_permission varchar(100) NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);

        DB::statement(<<<'SQL'
CREATE INDEX IF NOT EXISTS idx_activity_notifications_tab_created
    ON public.activity_notifications (tab, created_at DESC);
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE IF NOT EXISTS public.activity_notification_reads (
    notification_id uuid NOT NULL REFERENCES public.activity_notifications(notification_id) ON DELETE CASCADE,
    user_id uuid NOT NULL REFERENCES public.app_users(user_id) ON DELETE CASCADE,
    read_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id, user_id)
);
SQL);

        DB::statement(<<<'SQL'
CREATE INDEX IF NOT EXISTS idx_activity_notification_reads_user
    ON public.activity_notification_reads (user_id, read_at DESC);
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS public.activity_notification_reads;');
        DB::statement('DROP TABLE IF EXISTS public.activity_notifications;');
    }
};
