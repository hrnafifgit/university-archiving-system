<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Services\OperationalAlertService;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class StrictSequentialWorkflowAndFinalAdminTest extends TestCase
{
    use DatabaseTransactions;

    public function test_workflow_strictly_enforces_hierarchy_up_to_super_admin_final_approval(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        // كادر جديد يحتاج إلى سلسلة الاعتماد الكاملة
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. حسان المتسلسل '.$suffix,
            'phone_number' => '777111222',
        ], 'academic');

        // إنشاء المستخدمين في كل مستوى
        $deptHead = $this->createScopedUser('department', 'FACULTY_ADMIN', $org['deptA1']->organizational_unit_id);
        $dean = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // مقدم الطلب: مستخدم بالقسم
        $requester = $this->createScopedUser('department', 'COLLEGE_DATA_ENTRY', $org['deptA1']->organizational_unit_id);

        $cr = WorkflowService::submitChangeRequest(
            $requester,
            $emp,
            'personal_data',
            ['phone_number' => '777999888'],
            'employees',
            $emp->employee_id,
            ['phone_number' => '777111222'],
            'طلب تعديل متسلسل لاختبار المراحل',
            'modification',
            'academic_affairs',
            'college_office'
        );

        $chain = WorkflowService::approvalChainFor($cr);
        $this->assertSame(['dept', 'faculty', 'university', 'system'], $chain);
        $this->assertSame('dept', WorkflowService::currentStage($cr));

        // 1. محاولة تجاوز القسم مباشرة إلى الكلية أو الجامعة أو مدير النظام تُرفض
        $this->actingAsAppUser($dean);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'faculty',
        ])->assertRedirect()->assertSessionHas('error');

        $this->actingAsAppUser($superAdmin);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('pending', $cr->fresh()->status);
        $this->assertSame('777111222', $emp->fresh()->phone_number);

        // 2. رئيس القسم يعتمد أولاً -> ينتقل الطلب إلى الكلية
        $this->actingAsAppUser($deptHead);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'dept',
            'notes' => 'موافقة رئيس القسم',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $cr->fresh()->status);
        $this->assertSame('faculty', WorkflowService::currentStage($cr->fresh()));

        // 3. عميد الكلية يعتمد -> ينتقل إلى الشؤون الأكاديمية بالجامعة
        $this->actingAsAppUser($dean);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'faculty',
            'notes' => 'موافقة عميد الكلية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $cr->fresh()->status);
        $this->assertSame('university', WorkflowService::currentStage($cr->fresh()));

        // 4. الشؤون الأكاديمية تؤكد -> ينتقل إلى مدير النظام (system / admin)
        $this->actingAsAppUser($acadManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'تأكيد الشؤون الأكاديمية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('in_review', $cr->fresh()->status);
        $this->assertSame('system', WorkflowService::currentStage($cr->fresh()));
        // لم تطبق التعديلات بعد لأن الاعتماد النهائي لمدير النظام فقط
        $this->assertSame('777111222', $emp->fresh()->phone_number);

        // 5. شاشة متابعة الطلبات تعرض فلتر "بانتظار دوري الآن" لمدير النظام وتظهر بيانات المرسل والكلية
        $this->actingAsAppUser($superAdmin);
        $indexResp = $this->get(route('change_requests.index', ['queue' => 'my_turn']));
        $indexResp->assertStatus(200)
            ->assertSee($cr->reference_code)
            ->assertSee($requester->username);

        // 6. مدير النظام (admin) ينفذ الاعتماد النهائي -> status = applied وتتحدث البيانات فعلياً
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'digital_signature' => 'AdminFinalSignature',
            'notes' => 'اعتماد وتطبيق نهائي في النظام',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $cr->fresh()->status);
        $this->assertSame('777999888', $emp->fresh()->phone_number);
    }

    public function test_operational_alerts_directed_only_to_current_stage_owner_and_scoped_properly(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. تنبيهات متقدمة '.$suffix,
        ], 'hourly');
        $emp->hourlyContractor()->update([
            'job_classification' => 'إداري',
        ]);
        $emp->refresh();

        $sender = $this->createScopedUser('faculty', 'COLLEGE_DATA_ENTRY', $org['facultyA']->organizational_unit_id);
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER');
        $acadManager = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // طلب موجه للموارد البشرية
        $cr = WorkflowService::submitChangeRequest(
            $sender,
            $emp,
            'hourly_data',
            ['weekly_hours' => 20],
            'hourly_contractors',
            $emp->employee_id,
            ['weekly_hours' => 10],
            'طلب ساعات',
            'modification',
            'hr'
        );

        $alertService = app(OperationalAlertService::class);
        $alertService->scanAndCache(true);

        // 1. مقدم الطلب نفسه لا يستقبل تنبيهاً يطلب منه مراجعة طلبه
        $senderAlerts = $alertService->alertsForUser($sender);
        $this->assertNull(collect($senderAlerts['alerts'])->firstWhere('employee_id', $emp->employee_id));

        // 2. الشؤون الأكاديمية لا تستقبل تنبيه طلب موجّه للموارد البشرية
        $acadAlerts = $alertService->alertsForUser($acadManager);
        $this->assertNull(collect($acadAlerts['alerts'])->firstWhere('employee_id', $emp->employee_id));

        // 3. الموارد البشرية تستقبل التنبيه لأن الطلب في مرحلة الجامعة وموجه للموارد البشرية
        $hrAlerts = $alertService->alertsForUser($hrManager);
        $hrAlert = collect($hrAlerts['alerts'])->firstWhere('employee_id', $emp->employee_id);
        $this->assertNotNull($hrAlert);
        $this->assertStringContainsString($sender->username, $hrAlert['summary']);

        // 4. مدير النظام لا يأتيه التنبيه الآن لأن المرحلة الحالية هي الموارد البشرية
        $adminAlertsBefore = $alertService->alertsForUser($superAdmin);
        $this->assertNull(collect($adminAlertsBefore['alerts'])->firstWhere('employee_id', $emp->employee_id));

        // 5. بعد مراجعة الموارد البشرية، يتحول التنبيه إلى مدير النظام admin
        $this->actingAsAppUser($hrManager);
        $this->post(route('change_requests.process', $cr->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
        ])->assertRedirect();

        $alertService->scanAndCache(true);

        $adminAlertsAfter = $alertService->alertsForUser($superAdmin);
        $adminTargetAlert = collect($adminAlertsAfter['alerts'])->firstWhere('employee_id', $emp->employee_id);
        $this->assertNotNull($adminTargetAlert);
        $this->assertStringContainsString('بانتظار مدير النظام', $adminTargetAlert['title']);
    }
}
