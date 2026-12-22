<?php

use App\Models\AppUser;
use App\Support\StaffConstants;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * إزالة صلاحية change_requests.create الزائدة؛ لأن رفع طلبات التعديل أصبح محكوماً
     * بصلاحية الشاشة المصدرية (profile.update / employees.create|update / archive.create|update / decisions.create|update).
     */
    public function up(): void
    {
        $perm = DB::table('app_permissions')
            ->where('permission_code', 'change_requests.create')
            ->first(['permission_id']);

        if (! $perm) {
            return;
        }

        $permId = (string) $perm->permission_id;

        $roleUserIds = DB::table('role_permissions')
            ->join('user_roles', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->where('role_permissions.permission_id', $permId)
            ->pluck('user_roles.user_id');

        $directUserIds = DB::table('user_permissions')
            ->where('permission_id', $permId)
            ->pluck('user_id');

        $affectedUserIds = $roleUserIds->merge($directUserIds)->unique()->values();

        DB::table('role_permissions')->where('permission_id', $permId)->delete();
        DB::table('user_permissions')->where('permission_id', $permId)->delete();
        DB::table('app_permissions')->where('permission_id', $permId)->delete();

        foreach ($affectedUserIds as $uid) {
            AppUser::forgetAuthCache((string) $uid);
        }
    }

    public function down(): void
    {
        $perm = DB::table('app_permissions')
            ->where('permission_code', 'change_requests.create')
            ->first(['permission_id']);

        if (! $perm) {
            $permId = Str::uuid()->toString();
            DB::table('app_permissions')->insert([
                'permission_id' => $permId,
                'permission_code' => 'change_requests.create',
                'screen_name' => 'شاشة الاعتمادات',
                'operation_name' => 'إضافة',
            ]);
        } else {
            $permId = (string) $perm->permission_id;
        }

        $managerRoleCodes = [
            'SUPER_ADMIN',
            'FACULTY_ADMIN',
            'HR_MANAGER',
            'ACADEMIC_AFFAIRS_MANAGER',
        ];

        $roles = DB::table('app_roles')
            ->whereIn('role_code', $managerRoleCodes)
            ->get(['role_id']);

        foreach ($roles as $role) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->role_id,
                'permission_id' => $permId,
            ]);
        }

        $affectedUserIds = DB::table('user_roles')
            ->join('app_roles', 'app_roles.role_id', '=', 'user_roles.role_id')
            ->whereIn('app_roles.role_code', array_keys(StaffConstants::ROLE_PROFILES))
            ->pluck('user_roles.user_id')
            ->unique();

        foreach ($affectedUserIds as $uid) {
            AppUser::forgetAuthCache((string) $uid);
        }
    }
};
