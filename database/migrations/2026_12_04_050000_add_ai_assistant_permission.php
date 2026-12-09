<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $payload = [
            'screen_key' => 'ai_assistant',
            'action_key' => 'view',
            'sort_order' => 15,
            'screen_name' => 'المساعد الذكي',
            'operation_name' => 'استخدام',
            'description' => 'عرض واجهة المساعد الذكي واستخدام أدواته ضمن نطاق بيانات المستخدم',
        ];

        $existing = DB::table('app_permissions')->where('permission_code', 'ai_assistant.view')->first();
        if ($existing) {
            DB::table('app_permissions')->where('permission_id', $existing->permission_id)->update($payload);
            $permissionId = $existing->permission_id;
        } else {
            $permissionId = (string) Str::uuid();
            DB::table('app_permissions')->insert(array_merge($payload, [
                'permission_id' => $permissionId,
                'permission_code' => 'ai_assistant.view',
            ]));
        }

        $superAdminRoleId = DB::table('app_roles')->where('role_code', 'SUPER_ADMIN')->value('role_id');
        if ($superAdminRoleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $superAdminRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('app_permissions')
            ->where('permission_code', 'ai_assistant.view')
            ->value('permission_id');

        if ($permissionId) {
            DB::table('role_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('user_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('app_permissions')->where('permission_id', $permissionId)->delete();
        }
    }
};
