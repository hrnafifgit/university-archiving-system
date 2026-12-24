<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class UnifiedAuthorizationPolicyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_policy_requires_permission_and_matching_organizational_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $inScopeEmployee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'academic'
        );

        $this->assertTrue($user->hasPermission('employees.view'));
        $this->assertTrue(Gate::forUser($user)->allows('view', $inScopeEmployee));
        $this->assertFalse(Gate::forUser($user)->allows('view', $employee));

        $this->actingAsAppUser($user);
        $this->getJson(route('employees.show', $employee->employee_id))->assertForbidden();
    }

    public function test_employee_policy_rejects_other_staff_domains_within_the_same_organizational_scope(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $inDomainEmployee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'academic'
        );

        $this->assertTrue($user->hasPermission('employees.view'));
        $this->assertTrue(Gate::forUser($user)->allows('view', $inDomainEmployee));
        $this->assertFalse(Gate::forUser($user)->allows('view', $employee));

        $this->actingAsAppUser($user);
        $this->getJson(route('employees.show', $employee->employee_id))->assertForbidden();
    }

    public function test_change_request_requester_cannot_approve_their_own_request(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $user = $this->createScopedUser('university', 'HR_MANAGER', $org['root']->organizational_unit_id, null, 'administrative');
        $changeRequest = ChangeRequest::create([
            'employee_id' => $employee->employee_id,
            'requested_by_user_id' => $user->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '771234567'],
            'status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->assertTrue($user->hasPermission('change_requests.approve'));
        $this->assertFalse(Gate::forUser($user)->allows('approve', $changeRequest));

        $this->actingAsAppUser($user);
        $this->postJson(route('change_requests.process', $changeRequest->request_id), [
            'action' => 'approved',
            'notes' => 'Self approval attempt',
        ])->assertForbidden();

        $this->assertSame('pending', $changeRequest->fresh()->status);
    }

    public function test_change_request_creation_policy_allows_an_in_scope_employee_when_permission_is_present(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['employees.update']
        );

        $this->assertFalse($user->hasPermission('change_requests.create'));
        $this->assertTrue($user->hasPermission('employees.update'));
        $this->assertTrue(Gate::forUser($user)->allows('createChangeRequest', $employee));
    }

    public function test_contract_policy_allows_hr_to_create_for_an_administrative_hourly_contractor(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');
        $user = $this->createScopedUser('university', 'HR_MANAGER', null, null, 'administrative');

        $this->assertTrue($user->canAccessEmployee($employee));
        $this->assertTrue(Employee::query()->visibleTo($user)->whereKey($employee->getKey())->exists());
        $this->assertTrue($employee->isHourly());
        $this->assertTrue($user->hasPermission('employees.create'));
        $this->assertTrue(Gate::forUser($user)->allows('createContract', $employee));
    }

    public function test_self_user_can_submit_a_change_request_for_their_own_employee_record(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $user = $this->createScopedUser(
            'self',
            'EMPLOYEE_SELF',
            null,
            $employee,
            'all',
            ['profile.update']
        );

        $this->assertTrue(Gate::forUser($user)->allows('createChangeRequest', $employee));

        $this->actingAsAppUser($user);
        $this->postJson(route('change_requests.store'), [
            'employee_id' => $employee->employee_id,
            'target_table' => 'employees',
            'requested_values' => ['phone_number' => '771234567'],
        ])->assertOk();
    }
}
