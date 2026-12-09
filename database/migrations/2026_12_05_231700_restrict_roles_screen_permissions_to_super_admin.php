<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $permissionIds = DB::table('app_permissions')
                ->where('screen_key', 'roles')
                ->orWhere('permission_code', 'like', 'roles.%')
                ->pluck('permission_id');

            if ($permissionIds->isEmpty()) {
                return;
            }

            $superAdminRoleId = DB::table('app_roles')
                ->where('role_code', 'SUPER_ADMIN')
                ->value('role_id');

            if ($superAdminRoleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $superAdminRoleId,
                        'permission_id' => $permissionId,
                    ]);
                }

                DB::table('role_permissions')
                    ->whereIn('permission_id', $permissionIds)
                    ->where('role_id', '!=', $superAdminRoleId)
                    ->delete();
            } else {
                DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            }

            $superAdminUserIds = $superAdminRoleId
                ? DB::table('user_roles')->where('role_id', $superAdminRoleId)->pluck('user_id')
                : collect();

            $directPermissions = DB::table('user_permissions')->whereIn('permission_id', $permissionIds);
            if ($superAdminUserIds->isNotEmpty()) {
                $directPermissions->whereNotIn('user_id', $superAdminUserIds);
            }
            $directPermissions->delete();
        });
    }

    public function down(): void
    {
        // Keep roles-screen permissions restricted to SUPER_ADMIN on rollback.
    }
};
