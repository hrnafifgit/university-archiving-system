<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_permissions', function (Blueprint $table) {
            if (! Schema::hasColumn('app_permissions', 'screen_key')) {
                $table->string('screen_key', 60)->nullable()->index();
            }
            if (! Schema::hasColumn('app_permissions', 'action_key')) {
                $table->string('action_key', 30)->nullable()->index();
            }
            if (! Schema::hasColumn('app_permissions', 'sort_order')) {
                $table->smallInteger('sort_order')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_permissions', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['screen_key', 'action_key', 'sort_order'],
                fn (string $col) => Schema::hasColumn('app_permissions', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
