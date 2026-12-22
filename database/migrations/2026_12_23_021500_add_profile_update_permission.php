<?php

use App\Models\AppUser;
use App\Support\StaffConstants;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * إضافة صلاحية profile.update (رفع طلب تعديل للملف الشخصي) وجعل صف الملف الشخصي مستقلاً عن صف الاعتمادات.
     */
    public function up(): void
    {
        $meta = StaffConstants::PERMISSION_METADATA['profile.update'] ?? [
            'screen_name' => 'الملف الشخصي',
            'operation_name' => 'تعديل',
        ];

        $perm = DB::table('app_permissions')
            ->where('permission_code', 'profile.update')
            ->first();

        if (! $perm) {
            $permId = Str::uuid()->toString();
            DB::table('app_permissions')->insert([
                'permission_id' => $permId,
                'permission_code' => 'profile.update',
                'screen_name' => $meta['screen_name'],
                'operation_name' => $meta['operation_name'],
            ]);
        } else {
            $permId = (string) $perm->permission_id;
            DB::table('app_permissions')
                ->where('permission_id', $permId)
                ->update([
                    'screen_name' => $meta['screen_name'],
                    'operation_name' => $meta['operation_name'],
                ]);
        }

        // ربط profile.update بجميع الأدوار القياسية المعتمدة
        $standardRoleCodes = array_keys(StaffConstants::ROLE_PROFILES);
        $standardRoles = DB::table('app_roles')
            ->whereIn('role_code', $standardRoleCodes)
            ->get(['role_id', 'role_code']);

        foreach ($standardRoles as $role) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->role_id,
                'permission_id' => $permId,
            ]);
        }

        // فصل دور EMPLOYEE_SELF عن صلاحيات صف الاعتمادات (الاكتفاء بـ profile.view + profile.update)
        $selfRole = DB::table('app_roles')
            ->where('role_code', 'EMPLOYEE_SELF')
            ->first(['role_id']);

        if ($selfRole) {
            $crPermIds = DB::table('app_permissions')
                ->whereIn('permission_code', ['change_requests.view', 'change_requests.create', 'change_requests.approve'])
                ->pluck('permission_id')
                ->all();

            if (! empty($crPermIds)) {
                DB::table('role_permissions')
                    ->where('role_id', $selfRole->role_id)
                    ->whereIn('permission_id', $crPermIds)
                    ->delete();
            }
        }

        $affectedUserIds = DB::table('user_roles')
            ->join('app_roles', 'app_roles.role_id', '=', 'user_roles.role_id')
            ->whereIn('app_roles.role_code', $standardRoleCodes)
            ->pluck('user_roles.user_id')
            ->unique();

        foreach ($affectedUserIds as $uid) {
            AppUser::forgetAuthCache((string) $uid);
        }
    }

    public function down(): void
    {
        $selfRole = DB::table('app_roles')
            ->where('role_code', 'EMPLOYEE_SELF')
            ->first(['role_id']);

        if ($selfRole) {
            $crPermIds = DB::table('app_permissions')
                ->whereIn('permission_code', ['change_requests.view', 'change_requests.create'])
                ->pluck('permission_id')
                ->all();

            foreach ($crPermIds as $pid) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $selfRole->role_id,
                    'permission_id' => $pid,
                ]);
            }
        }

        $perm = DB::table('app_permissions')
            ->where('permission_code', 'profile.update')
            ->first(['permission_id']);

        if ($perm) {
            DB::table('role_permissions')->where('permission_id', $perm->permission_id)->delete();
            DB::table('user_permissions')->where('permission_id', $perm->permission_id)->delete();
            DB::table('app_permissions')->where('permission_id', $perm->permission_id)->delete();
        }
    }
};
