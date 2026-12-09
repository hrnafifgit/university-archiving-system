<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $role = DB::table('app_roles')
                ->where('role_code', 'COLLEGE_DATA_ENTRY')
                ->first();

            if (! $role) {
                return;
            }

            if (DB::table('user_roles')->where('role_id', $role->role_id)->exists()) {
                throw new RuntimeException(
                    'Cannot remove COLLEGE_DATA_ENTRY while users are still assigned to it.'
                );
            }

            DB::table('role_permissions')->where('role_id', $role->role_id)->delete();
            DB::table('app_roles')->where('role_id', $role->role_id)->delete();
        });
    }

    public function down(): void
    {
        // The removed role and its permission mappings cannot be restored safely.
    }
};
