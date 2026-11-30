<?php

use App\Support\StaffConstants;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_permissions') || ! Schema::hasTable('app_roles') || ! Schema::hasTable('app_users')) {
            return;
        }

        // 1. ضمان وجود كافة الصلاحيات الـ 36 القياسية (الشاشة × الإجراء) ببياناتها الوصفية الكاملة
        foreach (StaffConstants::PERMISSION_METADATA as $code => $meta) {
            $payload = [
                'screen_key' => $meta['screen_key'] ?? null,
                'action_key' => $meta['action_key'] ?? null,
                'sort_order' => $meta['sort_order'] ?? 0,
                'screen_name' => $meta['screen_name'],
                'operation_name' => $meta['operation_name'],
                'description' => $meta['description'],
            ];

            $existing = DB::table('app_permissions')->where('permission_code', $code)->first();
            if ($existing) {
                DB::table('app_permissions')
                    ->where('permission_id', $existing->permission_id)
                    ->update($payload);
            } else {
                DB::table('app_permissions')->insert(array_merge([
                    'permission_id' => Str::uuid()->toString(),
                    'permission_code' => $code,
                ], $payload));
            }
        }

        $canonicalIdsByCode = DB::table('app_permissions')
            ->whereIn('permission_code', StaffConstants::ALL_PERMISSIONS)
            ->pluck('permission_id', 'permission_code')
            ->all();

        // 2. ترحيل الصلاحيات القديمة أو *.edit في role_permissions (للأدوار المخصصة) و user_permissions إلى الرموز الحديثة قبل حذف التراثية
        $legacyToCanonical = array_merge(StaffConstants::LEGACY_PERMISSION_ALIASES, [
            'employees.edit' => ['employees.update'],
            'decisions.edit' => ['decisions.update'],
            'archive.edit' => ['archive.update'],
            'master_data.edit' => ['master_data.update'],
        ]);

        $nonCanonicalPerms = DB::table('app_permissions')
            ->whereNotIn('permission_code', StaffConstants::ALL_PERMISSIONS)
            ->get(['permission_id', 'permission_code']);

        $builtInRoleIds = DB::table('app_roles')
            ->whereIn('role_code', array_keys(StaffConstants::ROLE_PROFILES))
            ->pluck('role_id')
            ->all();

        foreach ($nonCanonicalPerms as $oldPerm) {
            $mappedCodes = $legacyToCanonical[$oldPerm->permission_code] ?? [];
            $targetPermIds = [];
            foreach ($mappedCodes as $targetCode) {
                if (isset($canonicalIdsByCode[$targetCode])) {
                    $targetPermIds[] = $canonicalIdsByCode[$targetCode];
                }
            }

            if ($targetPermIds !== []) {
                // ترحيل صلاحيات الأدوار المخصصة (غير القياسية)
                $customRoleRows = DB::table('role_permissions')
                    ->where('permission_id', $oldPerm->permission_id)
                    ->when($builtInRoleIds !== [], fn ($q) => $q->whereNotIn('role_id', $builtInRoleIds))
                    ->pluck('role_id');

                foreach ($customRoleRows as $customRoleId) {
                    foreach ($targetPermIds as $newPermId) {
                        DB::table('role_permissions')->insertOrIgnore([
                            'role_id' => $customRoleId,
                            'permission_id' => $newPermId,
                        ]);
                    }
                }

                // ترحيل الصلاحيات الاستثنائية للمستخدمين (user_permissions) مع استثناء شاشات مدير النظام لغير SUPER_ADMIN
                $userRows = DB::table('user_permissions')
                    ->where('permission_id', $oldPerm->permission_id)
                    ->pluck('user_id');

                $superAdminRoleId = DB::table('app_roles')->where('role_code', 'SUPER_ADMIN')->value('role_id');
                $superUserIds = $superAdminRoleId
                    ? DB::table('user_roles')->where('role_id', $superAdminRoleId)->pluck('user_id')->all()
                    : [];

                foreach ($userRows as $targetUserId) {
                    $isTargetSuper = in_array($targetUserId, $superUserIds, true);
                    foreach ($mappedCodes as $idx => $targetCode) {
                        if (! $isTargetSuper) {
                            $prefix = explode('.', $targetCode)[0] ?? '';
                            if (in_array($prefix, StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS, true)) {
                                continue;
                            }
                        }
                        if (isset($canonicalIdsByCode[$targetCode])) {
                            DB::table('user_permissions')->insertOrIgnore([
                                'user_id' => $targetUserId,
                                'permission_id' => $canonicalIdsByCode[$targetCode],
                            ]);
                        }
                    }
                }
            }
        }

        // حذف الصلاحيات التراثية/غير القياسية والربط المرتبط بها
        $obsoleteIds = $nonCanonicalPerms->pluck('permission_id')->all();
        if ($obsoleteIds !== []) {
            DB::table('role_permissions')->whereIn('permission_id', $obsoleteIds)->delete();
            DB::table('user_permissions')->whereIn('permission_id', $obsoleteIds)->delete();
            DB::table('app_permissions')->whereIn('permission_id', $obsoleteIds)->delete();
        }

        // 3. إعادة ضبط الأدوار الـ 9 القياسية وصلاحياتها ونطاقها الافتراضي (دون مساس بالأدوار المخصصة)
        foreach (StaffConstants::ROLE_PROFILES as $roleCode => $profile) {
            $role = DB::table('app_roles')->where('role_code', $roleCode)->first();
            if (! $role) {
                continue;
            }

            $defaultScope = $profile['scope_level'];
            $defaultTypes = $defaultScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes(null, $profile['data_domain']);

            DB::table('app_roles')
                ->where('role_id', $role->role_id)
                ->update([
                    'default_scope_level' => $defaultScope,
                    'allowed_staff_types' => json_encode($defaultTypes, JSON_UNESCAPED_UNICODE),
                ]);

            DB::table('role_permissions')->where('role_id', $role->role_id)->delete();
            foreach (StaffConstants::defaultPermissionsForRole($roleCode) as $permCode) {
                if (isset($canonicalIdsByCode[$permCode])) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $role->role_id,
                        'permission_id' => $canonicalIdsByCode[$permCode],
                    ]);
                }
            }
        }

        // 4. إصلاح حسابات المستخدمين المتأثرة بتخريب المصفوفة أو البيانات القديمة (مع بقاء الحسابات المخصصة)
        $users = DB::table('app_users')->get();
        foreach ($users as $user) {
            $roleCodes = DB::table('user_roles')
                ->join('app_roles', 'app_roles.role_id', '=', 'user_roles.role_id')
                ->where('user_roles.user_id', $user->user_id)
                ->pluck('app_roles.role_code')
                ->all();

            if ($roleCodes === ['EMPLOYEE_SELF']) {
                DB::table('app_users')
                    ->where('user_id', $user->user_id)
                    ->update([
                        'scope_level' => 'self',
                        'scope_unit_id' => null,
                        'data_domain' => 'self',
                        'allowed_staff_types' => json_encode([], JSON_UNESCAPED_UNICODE),
                    ]);
            } elseif ($roleCodes === ['ACADEMIC_AFFAIRS_MANAGER'] && $user->data_domain === 'academic_and_contractor') {
                DB::table('app_users')
                    ->where('user_id', $user->user_id)
                    ->update([
                        'data_domain' => 'academic',
                        'allowed_staff_types' => json_encode(['academic'], JSON_UNESCAPED_UNICODE),
                    ]);
            } elseif (! in_array('SUPER_ADMIN', $roleCodes, true) && $user->scope_level === 'system') {
                $primaryCode = $roleCodes[0] ?? 'EMPLOYEE_SELF';
                $fallbackScope = StaffConstants::ROLE_PROFILES[$primaryCode]['scope_level'] ?? 'self';
                if ($fallbackScope === 'system') {
                    $fallbackScope = 'university';
                }
                DB::table('app_users')
                    ->where('user_id', $user->user_id)
                    ->update([
                        'scope_level' => $fallbackScope,
                    ]);
            }
        }

        // 5. تصحيح توجيه طلبات المتعاقدين المفتوحة في قاعدة البيانات الحية لتتجه للموارد البشرية (hr)
        if (Schema::hasTable('change_requests') && Schema::hasTable('hourly_contractors')) {
            DB::table('change_requests')
                ->whereIn('status', ['pending', 'in_review'])
                ->where('competent_authority', 'academic_affairs')
                ->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('hourly_contractors')
                        ->whereColumn('hourly_contractors.employee_id', 'change_requests.employee_id');
                })
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('academic_staff')
                        ->whereColumn('academic_staff.employee_id', 'change_requests.employee_id');
                })
                ->update(['competent_authority' => 'hr']);
        }
    }

    public function down(): void
    {
        // ترحيل إصلاحي للبيانات لا يتطلب التراجع عنه
    }
};
