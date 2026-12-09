<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS trg_sync_hourly_contractor_to_contracts ON hourly_contractors');
        DB::statement('DROP TRIGGER IF EXISTS trg_sync_hourly_contractor_from_contract ON contractor_contracts');
        DB::statement('DROP FUNCTION IF EXISTS fn_sync_hourly_contractor_to_contracts()');
        DB::statement('DROP FUNCTION IF EXISTS fn_sync_hourly_contractor_from_contract()');

        Schema::table('hourly_contractors', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('hourly_contractors', 'contract_start_date') ? 'contract_start_date' : null,
                Schema::hasColumn('hourly_contractors', 'contract_end_date') ? 'contract_end_date' : null,
                Schema::hasColumn('hourly_contractors', 'weekly_hours') ? 'weekly_hours' : null,
            ]));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }

    public function down(): void
    {
        Schema::table('hourly_contractors', function (Blueprint $table) {
            if (! Schema::hasColumn('hourly_contractors', 'contract_start_date')) {
                $table->date('contract_start_date')->nullable();
            }
            if (! Schema::hasColumn('hourly_contractors', 'contract_end_date')) {
                $table->date('contract_end_date')->nullable();
            }
            if (! Schema::hasColumn('hourly_contractors', 'weekly_hours')) {
                $table->integer('weekly_hours')->nullable();
            }
        });
    }
};
