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
                'role_name' => 'مدير النظام (Super Admin)',
                'description' => 'صلاحيات تقنية وإدارية كاملة وشاملة على كل مكونات النظام وقواعد البيانات',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'UNIVERSITY_LEADERSHIP',
                'role_name' => 'قيادة الجامعة (رئيس الجامعة)',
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
                'role_code' => 'COLLEGE_DATA_ENTRY',
                'role_name' => 'مدخل بيانات الكلية (مسؤول نافذة)',
                'description' => 'إدخال بيانات موظفي ومتعاقدي الكلية ووثائقهم ورفع طلبات التعديل للمراجعة من الجهات المختصة دون اعتماد نهائي',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'HR_MANAGER',
                'role_name' => 'الموارد البشرية (الإداريون)',
                'description' => 'إدارة بيانات الموظفين الإداريين وقراراتهم وأرشيفهم بشكل كامل على مستوى الجامعة',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'ACADEMIC_AFFAIRS_MANAGER',
                'role_name' => 'الشؤون الأكاديمية (الأكاديميون والمتعاقدون)',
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
                'role_name' => 'الشؤون القانونية (القرارات)',
                'description' => 'إصدار وتعديل وحذف القرارات الإدارية واستعراض تقاريرها على مستوى الجامعة',
            ],
            [
                'role_id' => Str::uuid()->toString(),
                'role_code' => 'EMPLOYEE_SELF',
                'role_name' => 'الموظف (عرض الملف الشخصي فقط)',
                'description' => 'الاطلاع على بيانات الملف الشخصي للموظف فقط دون أي صلاحيات تعديل أو إضافة',
            ],
        ];

        $activeCodes = array_column($roles, 'role_code');
        DB::table('app_roles')->whereNotIn('role_code', $activeCodes)->delete();

        foreach ($roles as $role) {
            $existingRole = DB::table('app_roles')->where('role_code', $role['role_code'])->first();
            if ($existingRole) {
                DB::table('app_roles')->where('role_id', $existingRole->role_id)->update([
                    'role_name' => $role['role_name'],
                    'description' => $role['description'],
                ]);
            } else {
                DB::table('app_roles')->insert($role);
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

        // 3. ربط الأدوار بالصلاحيات المعيارية المعتمدة
        $permissionsByCode = DB::table('app_permissions')->pluck('permission_id', 'permission_code');
        $allRoles = DB::table('app_roles')->get();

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
            $superUserId = Str::uuid()->toString();
            DB::table('app_users')->insert([
                'user_id' => $superUserId,
                'employee_id' => null,
                'username' => 'admin',
                'password_hash' => Hash::make('admin123'),
                'is_active' => true,
                'scope_level' => 'system',
                'scope_unit_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $superUserId = $existingAdmin->user_id;
            DB::table('app_users')->where('user_id', $superUserId)->update([
                'scope_level' => 'system',
                'scope_unit_id' => null,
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
