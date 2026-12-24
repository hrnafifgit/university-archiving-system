<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('alerts', 'handled_by_user_id')) {
            Schema::table('alerts', function (Blueprint $table): void {
                $table->uuid('handled_by_user_id')->nullable()->after('handled_at');
                $table->index('handled_by_user_id', 'idx_alerts_handled_by_user_id');
                $table->foreign('handled_by_user_id', 'fk_alerts_handled_by_user_id')
                    ->references('user_id')
                    ->on('app_users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('alerts', 'handled_by_user_id')) {
            Schema::table('alerts', function (Blueprint $table): void {
                $table->dropForeign('fk_alerts_handled_by_user_id');
                $table->dropIndex('idx_alerts_handled_by_user_id');
                $table->dropColumn('handled_by_user_id');
            });
        }
    }
};
