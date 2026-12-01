<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Services\OperationalAlertService;
use App\Services\StatisticsService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemFixesRegressionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hr_and_academic_managers_have_university_approval_levels_and_contractor_routes_to_hr(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        $hrManager = $this->createScopedUser('university', 'HR_MANAGER');
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $leadership = $this->createScopedUser('university', 'UNIVERSITY_LEADERSHIP');

        $this->assertSame(['dept', 'faculty', 'university'], WorkflowService::allowedApprovalLevels($hrManager));
        $this->assertSame(['dept', 'faculty', 'university'], WorkflowService::allowedApprovalLevels($acadManager));
        $this->assertSame([], WorkflowService::allowedApprovalLevels($leadership));

        // 1. متعاقد يُنشأ بحالة pending يُحال إلى hr ويمكن لمدير الموارد البشرية اعتماده، بينما يُرفض من الشؤون الأكاديمية
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $this->post(route('employees.store'), [
            'full_name_ar' => 'أ. متعاقد اعتماد '.$suffix,
            'gender' => 'male',
            'staff_type' => 'hourly',
            'approval_status' => 'pending',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        $contractor = Employee::where('full_name_ar', 'أ. متعاقد اعتماد '.$suffix)->firstOrFail();
        $cr = $contractor->changeRequests()->where('request_type', 'accreditation')->firstOrFail();
        $this->assertSame('hr', $cr->competent_authority);

        $this->actingAsAppUser($acadManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'محاولة اعتماد متعاقد من الشؤون الأكاديمية',
        ])->assertRedirect()->assertSessionHas('error');

        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'تأكيد ومراجعة المتعاقد من الموارد البشرية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $cr->fresh()->status);
        $this->assertSame('under_review', $contractor->fresh()->approval_status);

        // الاعتماد النهائي الإلزامي من مدير النظام
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'notes' => 'اعتماد المتعاقد النهائي من مدير النظام',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $cr->fresh()->status);
        $this->assertSame('approved', $contractor->fresh()->approval_status);
    }

    public function test_statistics_service_filters_academic_and_contractor_and_administrative_domains(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. إحصاء أكاديمي'], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'م. إحصاء إداري'], 'administrative');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. إحصاء متعاقد'], 'hourly');

        $stats = app(StatisticsService::class);
        $scopeUnitIds = [$org['deptA1']->organizational_unit_id];

        $acadAndContract = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'academic_and_contractor',
        ], true);

        $this->assertSame(2, $acadAndContract['totalEmployees']);
        $this->assertSame(1, $acadAndContract['academicCount']);
        $this->assertSame(0, $acadAndContract['adminCount']);
        $this->assertSame(1, $acadAndContract['contractCount']);

        $academicOnly = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'academic',
        ], true);

        $this->assertSame(1, $academicOnly['totalEmployees']);
        $this->assertSame(1, $academicOnly['academicCount']);
        $this->assertSame(0, $academicOnly['adminCount']);
        $this->assertSame(0, $academicOnly['contractCount']);

        $adminAndHourly = $stats->getDashboardMetrics([
            'scope_unit_ids' => $scopeUnitIds,
            'data_domain' => 'administrative',
        ], true);

        $this->assertSame(2, $adminAndHourly['totalEmployees']);
        $this->assertSame(0, $adminAndHourly['academicCount']);
        $this->assertSame(1, $adminAndHourly['adminCount']);
        $this->assertSame(1, $adminAndHourly['contractCount']);
    }

    public function test_collective_decision_without_primary_employee_enforces_scope_and_triggers_alert(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $decType = DecisionType::where('requires_end_date', true)->firstOrFail();

        $decision = EmployeeDecision::create([
            'employee_id' => null,
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => 'GRP-MN-'.Str::upper(Str::random(4)),
            'annual_number' => '901',
            'decision_year' => (int) date('Y'),
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(5)->toDateString(),
            'is_valid' => true,
            'created_at' => now(),
        ]);
        $decision->employees()->sync([$empA->employee_id]);

        // مسؤول الكلية B ممنوع من تعديل أو حذف قرار جماعي يخص الكلية A حتى مع employee_id = null
        $facultyB = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $this->actingAsAppUser($facultyB);

        $this->put(route('decisions.update', $decision->decision_id), [
            'decision_type_id' => $decType->decision_type_id,
            'decision_number' => $decision->decision_number,
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'effective_end_date' => now()->addDays(5)->toDateString(),
        ])->assertStatus(403);

        $this->delete(route('decisions.destroy', $decision->decision_id))->assertStatus(403);

        // تنبيه انتهاء القرار الجماعي يُرصد في OperationalAlertService
        $alerts = app(OperationalAlertService::class)->scanAndCache(true);
        $found = collect($alerts['items'])->contains(
            fn ($item) => $item['category'] === 'decision_expiry'
                && str_contains((string) $item['alert_key'], $decision->decision_id)
        );
        $this->assertTrue($found);

        // التحقق من تحقق requires_end_date والترقيم السنوي التلقائي في ApiDecisionController
        $facultyA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $token = $this->postJson('/api/v1/auth/token', [
            'username' => $facultyA->username,
            'password' => 'secret123',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withToken($token)
            ->postJson('/api/v1/decisions', [
                'employee_id' => $empA->employee_id,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-END-'.Str::random(4),
                'issue_date' => now()->toDateString(),
                'effective_start_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('effective_end_date');

        $apiRes = $this->withToken($token)
            ->postJson('/api/v1/decisions', [
                'employee_id' => $empA->employee_id,
                'decision_type_id' => $decType->decision_type_id,
                'decision_number' => 'API-OK-'.Str::random(4),
                'issue_date' => now()->toDateString(),
                'effective_start_date' => now()->toDateString(),
                'effective_end_date' => now()->addDays(15)->toDateString(),
            ])
            ->assertStatus(201);

        $this->assertNotEmpty($apiRes->json('data.annual_number'));
    }
}
