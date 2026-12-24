<?php

use App\Models\AppUser;
use App\Support\StaffConstants;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * فصل صلاحية الملف الشخصي (profile.view) عن صلاحيتي دليل الكادر (employees.view) والأرشيف (archive.view).
     */
    public function up(): void
    {
        $profileMeta = StaffConstants::PERMISSION_METADATA['profile.view'] ?? [
            'screen_name' => 'الملف الشخصي',
            'operation_name' => 'عرض',
        ];

        $profilePerm = DB::table('app_permissions')
            ->where('permission_code', 'profile.view')
            ->first();

        if (! $profilePerm) {
            $profilePermId = Str::uuid()->toString();
            DB::table('app_permissions')->insert([
                'permission_id' => $profilePermId,
                'permission_code' => 'profile.view',
                'screen_name' => $profileMeta['screen_name'],
                'operation_name' => $profileMeta['operation_name'],
            ]);
        } else {
            $profilePermId = (string) $profilePerm->permission_id;
            DB::table('app_permissions')
                ->where('permission_id', $profilePermId)
                ->update([
                    'screen_name' => $profileMeta['screen_name'],
                    'operation_name' => $profileMeta['operation_name'],
                ]);
        }

        // ربط profile.view بجميع الأدوار القياسية المعتمدة (دون المساس بالأدوار المخصصة)
        $standardRoleCodes = array_keys(StaffConstants::ROLE_PROFILES);
        $standardRoles = DB::table('app_roles')
            ->whereIn('role_code', $standardRoleCodes)
            ->get(['role_id', 'role_code']);

        foreach ($standardRoles as $role) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->role_id,
                'permission_id' => $profilePermId,
            ]);
        }

        // إزالة employees.view و archive.view من دور EMPLOYEE_SELF القياسي فقط
        $selfRole = DB::table('app_roles')
            ->where('role_code', 'EMPLOYEE_SELF')
            ->first(['role_id']);

        if ($selfRole) {
            $directoryPermIds = DB::table('app_permissions')
                ->whereIn('permission_code', ['employees.view', 'archive.view'])
                ->pluck('permission_id')
                ->all();

            if (! empty($directoryPermIds)) {
                DB::table('role_permissions')
                    ->where('role_id', $selfRole->role_id)
                    ->whereIn('permission_id', $directoryPermIds)
                    ->delete();
            }
        }

        // مسح كاش الصلاحيات لجميع المستخدمين المرتبطين بالأدوار القياسية
        $affectedUserIds = DB::table('user_roles')
            ->join('app_roles', 'app_roles.role_id', '=', 'user_roles.role_id')
            ->whereIn('app_roles.role_code', $standardRoleCodes)
            ->pluck('user_roles.user_id')
            ->unique();

        foreach ($affectedUserIds as $uid) {
            AppUser::forgetAuthCache((string) $uid);
        }
    }

    /**
     * التراجع عن الفصل وإعادة الربط السابق لدور EMPLOYEE_SELF.
     */
    public function down(): void
    {
        $selfRole = DB::table('app_roles')
            ->where('role_code', 'EMPLOYEE_SELF')
            ->first(['role_id']);

        if ($selfRole) {
            $directoryPermIds = DB::table('app_permissions')
                ->whereIn('permission_code', ['employees.view', 'archive.view'])
                ->pluck('permission_id')
                ->all();

            foreach ($directoryPermIds as $permId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $selfRole->role_id,
                    'permission_id' => $permId,
                ]);
            }
        }

        $profilePerm = DB::table('app_permissions')
            ->where('permission_code', 'profile.view')
            ->first(['permission_id']);

        if ($profilePerm) {
            DB::table('role_permissions')->where('permission_id', $profilePerm->permission_id)->delete();
            DB::table('user_permissions')->where('permission_id', $profilePerm->permission_id)->delete();
            DB::table('app_permissions')->where('permission_id', $profilePerm->permission_id)->delete();
        }
    }
};
