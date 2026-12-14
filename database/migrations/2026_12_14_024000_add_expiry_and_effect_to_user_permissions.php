<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_permissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('user_permissions', 'expires_at')) {
                $table->timestampTz('expires_at')->nullable();
            }
            if (! Schema::hasColumn('user_permissions', 'effect')) {
                $table->string('effect', 10)->default('allow');
            }
        });

        DB::statement(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_user_permissions_effect'
                ) THEN
                    ALTER TABLE public.user_permissions
                        ADD CONSTRAINT chk_user_permissions_effect
                        CHECK (effect IN ('allow', 'deny'));
                END IF;
            END $$;
        SQL);

        DB::statement('CREATE INDEX IF NOT EXISTS ix_user_permissions_expires ON public.user_permissions (user_id, expires_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS public.ix_user_permissions_expires');
        DB::statement('ALTER TABLE public.user_permissions DROP CONSTRAINT IF EXISTS chk_user_permissions_effect');

        $cols = array_values(array_filter(
            ['expires_at', 'effect'],
            static fn (string $c): bool => Schema::hasColumn('user_permissions', $c)
        ));

        if ($cols !== []) {
            Schema::table('user_permissions', function (Blueprint $table) use ($cols): void {
                $table->dropColumn($cols);
            });
        }
    }
};
