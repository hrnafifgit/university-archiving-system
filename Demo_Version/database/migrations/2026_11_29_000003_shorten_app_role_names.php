<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $shortNames = [
            'SUPER_ADMIN' => 'مدير النظام',
            'UNIVERSITY_LEADERSHIP' => 'قيادة الجامعة',
            'FACULTY_ADMIN' => 'مسؤول الكلية',
            'COLLEGE_DATA_ENTRY' => 'مدخل بيانات الكلية',
            'HR_MANAGER' => 'الموارد البشرية',
            'ACADEMIC_AFFAIRS_MANAGER' => 'الشؤون الأكاديمية',
            'ARCHIVE_OFFICER' => 'مسؤول الأرشيف',
            'LEGAL_AFFAIRS' => 'الشؤون القانونية',
            'EMPLOYEE_SELF' => 'الموظف',
        ];

        foreach ($shortNames as $code => $name) {
            DB::table('app_roles')
                ->where('role_code', $code)
                ->update(['role_name' => $name]);
        }
    }

    public function down(): void
    {
        //
    }
};
