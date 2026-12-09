<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $payload = [
            'screen_key' => 'roles',
            'action_key' => 'delete',
            'sort_order' => 93,
            'screen_name' => 'شاشة الصلاحيات',
            'operation_name' => 'حذف',
            'description' => 'حذف الأدوار الوظيفية غير المرتبطة بمستخدمين',
        ];

        $existing = DB::table('app_permissions')->where('permission_code', 'roles.delete')->first();
        if ($existing) {
            DB::table('app_permissions')->where('permission_id', $existing->permission_id)->update($payload);
            $permissionId = $existing->permission_id;
        } else {
            $permissionId = (string) Str::uuid();
            DB::table('app_permissions')->insert(array_merge($payload, [
                'permission_id' => $permissionId,
                'permission_code' => 'roles.delete',
            ]));
        }

        $superAdminRoleId = DB::table('app_roles')->where('role_code', 'SUPER_ADMIN')->value('role_id');
        if ($superAdminRoleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $superAdminRoleId,
                'permission_id' => $permissionId,
            ]);
        }

        DB::table('role_permissions')
            ->whereIn('role_id', DB::table('app_roles')
                ->where('role_code', '!=', 'SUPER_ADMIN')
                ->pluck('role_id'))
            ->where('permission_id', $permissionId)
            ->delete();
    }

    public function down(): void
    {
        // Keep this permission as a system permission; do not remove it automatically.
    }
};
