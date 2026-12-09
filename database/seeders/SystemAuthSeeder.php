<?php

namespace Database\Seeders;

use App\Support\StaffConstants;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SystemAuthSeeder extends Seeder
{
    /**
     * Seed system roles, screen/operation permissions, and the default Super Admin account.
     */
    public function run(): void
    {
        // 1. تعريف الأدوار المعتمدة للنظام (8 أدوار واضحة)
        $roles = [
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'SUPER_ADMIN',
                'role_name' => 'مدير النظام',
                'description' => 'صلاحيات تقنية وإدارية كاملة وشاملة على كل مكونات النظام وقواعد البيانات',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'UNIVERSITY_LEADERSHIP',
                'role_name' => 'قيادة الجامعة',
                'description' => 'استعراض كافة الإحصائيات والتقارير التفصيلية على مستوى الجامعة دون تعديل أو إدخال',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'FACULTY_ADMIN',
                'role_name' => 'مسؤول الكلية',
                'description' => 'إدارة بيانات موظفي الكلية والقرارات والأرشيف وطلبات التعديل بشكل كامل ضمن نطاق الكلية',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'HR_MANAGER',
                'role_name' => 'الموارد البشرية',
                'description' => 'إدارة بيانات الموظفين الإداريين وقراراتهم وأرشيفهم بشكل كامل على مستوى الجامعة',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'ACADEMIC_AFFAIRS_MANAGER',
                'role_name' => 'الشؤون الأكاديمية',
                'description' => 'إدارة بيانات الأكاديميين والمتعاقدين وقراراتهم وأرشيفهم بشكل كامل على مستوى الجامعة',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'ARCHIVE_OFFICER',
                'role_name' => 'مسؤول الأرشيف',
                'description' => 'إدارة المستودع الرقمي ورفع وأرشفة الوثائق وإصداراتها واستعراض التقارير',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'LEGAL_AFFAIRS',
                'role_name' => 'الشؤون القانونية',
                'description' => 'إصدار وتعديل وحذف القرارات الإدارية واستعراض تقاريرها على مستوى الجامعة',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'EMPLOYEE_SELF',
                'role_name' => 'الموظف',
                'description' => 'الاطلاع على بيانات الملف الشخصي للموظف فقط دون أي صلاحيات تعديل أو إضافة',
            ],
        ];

        $rootUnitId = DB::table('organizational_units')->whereNull('parent_unit_id')->value('organizational_unit_id');

        foreach ($roles as $role) {
            $profile = StaffConstants::ROLE_PROFILES[$role['role_code']] ?? null;
            $defaultScope = $profile['scope_level'] ?? 'university';
            $defaultUnitId = $defaultScope === 'university' ? $rootUnitId : null;
            $defaultTypes = $defaultScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes(null, $profile['data_domain'] ?? 'all');

            $existingRole = DB::table('app_roles')->where('role_code', $role['role_code'])->first();
            if ($existingRole) {
                DB::table('app_roles')->where('role_id', $existingRole->role_id)->update([
                    'role_name' => $role['role_name'],
                    'description' => $role['description'],
                    'default_scope_level' => $defaultScope,
                    'default_scope_unit_id' => $defaultUnitId,
                    'allowed_staff_types' => json_encode($defaultTypes, JSON_UNESCAPED_UNICODE),
                ]);
            } else {
                DB::table('app_roles')->insert(array_merge($role, [
                    'default_scope_level' => $defaultScope,
                    'default_scope_unit_id' => $defaultUnitId,
                    'allowed_staff_types' => json_encode($defaultTypes, JSON_UNESCAPED_UNICODE),
                ]));
            }
        }

        // 2. تعريف الصلاحيات الوظيفية الدقيقة (الشاشة × الإجراء)
        $validCodes = array_keys(StaffConstants::PERMISSION_METADATA);
        DB::table('app_permissions')->whereNotIn('permission_code', $validCodes)->delete();

        foreach (StaffConstants::PERMISSION_METADATA as $code => $meta) {
            $existing = DB::table('app_permissions')->where('permission_code', $code)->first();
            $payload = [
                'screen_key' => $meta['screen_key'] ?? null,
                'action_key' => $meta['action_key'] ?? null,
                'sort_order' => $meta['sort_order'] ?? 0,
                'screen_name' => $meta['screen_name'],
                'operation_name' => $meta['operation_name'],
                'description' => $meta['description'],
            ];
            if ($existing) {
                DB::table('app_permissions')->where('permission_id', $existing->permission_id)->update($payload);
            } else {
                DB::table('app_permissions')->insert(array_merge([
                    'permission_id' => Str::uuid()->toString(),
                    'permission_code' => $code,
                ], $payload));
            }
        }

        // 3. ربط الأدوار القياسية بالصلاحيات المعيارية المعتمدة دون مسح أدوار مخصصة
        $permissionsByCode = DB::table('app_permissions')->pluck('permission_id', 'permission_code');
        $allRoles = DB::table('app_roles')
            ->whereIn('role_code', array_keys(StaffConstants::ROLE_PROFILES))
            ->get();

        foreach ($allRoles as $role) {
            DB::table('role_permissions')->where('role_id', $role->role_id)->delete();
            $codes = StaffConstants::defaultPermissionsForRole($role->role_code);
            foreach ($codes as $code) {
                if (isset($permissionsByCode[$code])) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $role->role_id,
                        'permission_id' => $permissionsByCode[$code],
                    ]);
                }
            }
        }

        // 4. إنشاء المستخدم الرئيسي للنظام (Super Admin User)
        $existingAdmin = DB::table('app_users')->where('username', 'admin')->first();

        if (! $existingAdmin) {
            $defaultPassword = trim((string) env('UAS_ADMIN_DEFAULT_PASSWORD', ''));
            if ($defaultPassword === '') {
                if (app()->isProduction()) {
                    throw new \RuntimeException('يجب تعيين المتغير البيئي UAS_ADMIN_DEFAULT_PASSWORD بكلمة مرور قوية قبل تشغيل البذر في بيئة الإنتاج.');
                }

                $defaultPassword = 'admin123';
            }

            $superUserId = Str::uuid()->toString();
            DB::table('app_users')->insert([
                'user_id' => $superUserId,
                'employee_id' => null,
                'username' => 'admin',
                'password_hash' => Hash::make($defaultPassword),
                'is_active' => true,
                'scope_level' => 'university',
                'scope_unit_id' => $rootUnitId,
                'is_unit_manager' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $superUserId = $existingAdmin->user_id;
            DB::table('app_users')->where('user_id', $superUserId)->update([
                'scope_level' => 'university',
                'scope_unit_id' => $rootUnitId,
                'is_unit_manager' => false,
                'is_active' => true,
                'updated_at' => now(),
            ]);
        }

        // 5. تعيين دور SUPER_ADMIN للمستخدم admin
        $superAdminRole = DB::table('app_roles')->where('role_code', 'SUPER_ADMIN')->first();
        if ($superAdminRole) {
            DB::table('user_roles')->insertOrIgnore([
                'user_id' => $superUserId,
                'role_id' => $superAdminRole->role_id,
            ]);
        }
    }
}
