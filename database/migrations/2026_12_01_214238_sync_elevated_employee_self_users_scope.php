<?php

use App\Support\StaffConstants;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $employeeRole = DB::table('app_roles')
            ->where('role_code', 'EMPLOYEE_SELF')
            ->first();

        if (! $employeeRole) {
            return;
        }

        $roleScope = (string) ($employeeRole->default_scope_level ?? 'self');
        if ($roleScope === 'self') {
            return;
        }

        $rawTypes = json_decode((string) ($employeeRole->allowed_staff_types ?? '[]'), true);
        $normalizedTypes = StaffConstants::normalizeStaffTypes(
            is_array($rawTypes) ? $rawTypes : [],
            $employeeRole->default_data_domain ?? 'all'
        );

        if ($normalizedTypes === [] || $normalizedTypes === ['self']) {
            $normalizedTypes = ['all'];
        }

        $legacyDomain = (in_array('all', $normalizedTypes, true) || count($normalizedTypes) !== 1)
            ? 'all'
            : $normalizedTypes[0];

        $singleRoleUserIds = DB::table('user_roles')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('user_id');

        if ($singleRoleUserIds->isEmpty()) {
            return;
        }

        $targetUserIds = DB::table('app_users')
            ->join('user_roles', 'app_users.user_id', '=', 'user_roles.user_id')
            ->where('user_roles.role_id', $employeeRole->role_id)
            ->whereIn('app_users.user_id', $singleRoleUserIds)
            ->where('app_users.scope_level', 'self')
            ->pluck('app_users.user_id');

        if ($targetUserIds->isEmpty()) {
            return;
        }

        DB::table('app_users')
            ->whereIn('user_id', $targetUserIds)
            ->update([
                'scope_level' => $roleScope,
                'data_domain' => $legacyDomain,
                'allowed_staff_types' => json_encode(array_values($normalizedTypes)),
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive data sync: intentionally left without automatic downgrade.
    }
};
