<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $roots = DB::table('organizational_units')
            ->whereNull('parent_unit_id')
            ->orderByRaw("CASE WHEN unit_name_ar = 'جامعة إب' THEN 0 WHEN unit_type = 'university' THEN 1 ELSE 2 END")
            ->orderBy('created_at')
            ->get(['organizational_unit_id', 'unit_name_ar']);

        if ($roots->count() > 1) {
            $primaryRootId = $roots->first()->organizational_unit_id;
            $secondaryRootIds = $roots->skip(1)->pluck('organizational_unit_id')->all();

            DB::table('organizational_units')
                ->whereIn('parent_unit_id', $secondaryRootIds)
                ->update(['parent_unit_id' => $primaryRootId]);

            DB::table('employee_organizational_units')
                ->whereIn('organizational_unit_id', $secondaryRootIds)
                ->update(['organizational_unit_id' => $primaryRootId]);

            DB::table('app_users')
                ->whereIn('scope_unit_id', $secondaryRootIds)
                ->update(['scope_unit_id' => $primaryRootId]);

            DB::table('organizational_units')
                ->whereIn('organizational_unit_id', $secondaryRootIds)
                ->delete();
        }

        // توحيد مسمى الكليات في البيانات الفعلية إلى faculty
        DB::table('organizational_units')
            ->where('unit_type', 'college')
            ->update(['unit_type' => 'faculty']);

        // فرض جذر وحيد فقط (parent_unit_id IS NULL) على مستوى PostgreSQL
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS org_units_single_root_unique ON organizational_units ((1)) WHERE parent_unit_id IS NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS org_units_single_root_unique');
    }
};
