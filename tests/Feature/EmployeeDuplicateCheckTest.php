<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EmployeeDuplicateCheckTest extends TestCase
{
    use DatabaseTransactions;

    public function test_detects_existing_name_and_employee_number_with_only_boolean_flags(): void
    {
        $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'إبراهيم محمد الحداد',
            'employee_number' => 'EMP-DUP-101',
        ]);

        $response = $this->getJson(route('employees.check_duplicate', [
            'full_name_ar' => 'ابراهيم محمد الحداد',
            'employee_number' => 'emp-dup-101',
        ]));

        $response->assertOk()
            ->assertExactJson([
                'name_exists' => true,
                'employee_number_exists' => true,
            ]);

        $this->getJson(route('employees.check_duplicate', [
            'full_name_ar' => 'اسم غير مسجل إطلاقاً',
            'employee_number' => 'EMP-NOT-FOUND-999',
        ]))->assertOk()->assertExactJson([
            'name_exists' => false,
            'employee_number_exists' => false,
        ]);

        $this->getJson(route('employees.check_duplicate', [
            'full_name_ar' => $employee->full_name_ar,
            'employee_number' => $employee->employee_number,
            'exclude_id' => $employee->employee_id,
        ]))->assertOk()->assertExactJson([
            'name_exists' => false,
            'employee_number_exists' => false,
        ]);
    }

    public function test_detects_inactive_and_out_of_scope_employee_duplicates(): void
    {
        $org = $this->createOrgHierarchy();
        $existing = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar' => 'خالد سالم العريقي',
            'employee_number' => 'EMP-OUT-202',
            'is_active' => false,
        ]);

        $user = $this->createScopedUser(
            'department',
            'EMPLOYEE_SELF',
            $org['deptA1']->organizational_unit_id,
            null,
            'all',
            ['employees.create']
        );
        $this->actingAsAppUser($user);

        $this->getJson(route('employees.check_duplicate', [
            'full_name_ar' => $existing->full_name_ar,
            'employee_number' => $existing->employee_number,
        ]))->assertOk()->assertExactJson([
            'name_exists' => true,
            'employee_number_exists' => true,
        ]);
    }

    public function test_requires_create_or_update_permission_for_duplicate_check(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'ناصر علي الشرعبي',
            'employee_number' => 'EMP-SEC-303',
        ]);

        $viewer = $this->createScopedUser(
            'department',
            'EMPLOYEE_SELF',
            $org['deptA1']->organizational_unit_id,
            $employee,
            'self'
        );
        $this->actingAsAppUser($viewer);

        $this->getJson(route('employees.check_duplicate', [
            'full_name_ar' => $employee->full_name_ar,
            'employee_number' => $employee->employee_number,
        ]))->assertForbidden();
    }

    public function test_create_screen_renders_duplicate_check_hooks_and_warnings(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->get(route('employees.create'));

        $response->assertOk()
            ->assertSee('data-duplicate-check-url="'.route('employees.check_duplicate').'"', false)
            ->assertSee('id="full_name_duplicate_warning"', false)
            ->assertSee('id="employee_number_duplicate_warning"', false)
            ->assertSee('هذا الاسم مسجل مسبقاً في قاعدة البيانات.', false)
            ->assertSee('هذا الرقم الوظيفي مسجل مسبقاً في قاعدة البيانات.', false);
    }
}
