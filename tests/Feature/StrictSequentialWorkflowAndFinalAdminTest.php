<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\EmployeeQualification;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\QualificationLevel;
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
        $requester = $this->createScopedUser(
            'department',
            'UNIVERSITY_LEADERSHIP',
            $org['deptA1']->organizational_unit_id,
            null,
            'all',
            ['change_requests.create']
        );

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
        $emp->hourlyContractor->update([
            'job_classification' => 'إداري',
        ]);
        $emp->refresh();

        $sender = $this->createScopedUser(
            'university',
            'UNIVERSITY_LEADERSHIP',
            null,
            null,
            'all',
            ['change_requests.create']
        );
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

    public function test_non_super_admin_edits_and_qualifications_queue_for_approval_and_hide_until_reached(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أ. موظف قيد الاعتماد '.$suffix,
            'phone_number' => '777000111',
        ], 'administrative');

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $hrManager = $this->createScopedUser('university', 'HR_MANAGER');
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // 1. مسؤول الكلية يحاول تعديل رقم الهاتف وإضافة مؤهل -> لا يتعدل الجدول مباشرة بل ينشأ ChangeRequest
        $this->actingAsAppUser($facultyAdmin);
        $this->put(route('employees.update.basic', $emp->employee_id), [
            'full_name_ar' => $emp->full_name_ar,
            'gender' => 'male',
            'phone_number' => '777888777',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('777000111', $emp->fresh()->phone_number);

        $qualLevel = QualificationLevel::firstOrFail();
        $this->post(route('employees.qualifications.store', $emp->employee_id), [
            'qualification_level_id' => $qualLevel->qualification_level_id,
            'degree_title' => 'دبلوم عالي '.$suffix,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(0, EmployeeQualification::where('employee_id', $emp->employee_id)->count());

        $phoneCr = ChangeRequest::where('employee_id', $emp->employee_id)
            ->where('target_table', 'employees')
            ->latest('submitted_at')
            ->firstOrFail();

        // 2. مدير النظام لا يرى الطلب في الواجهة قبل موافقة الموارد البشرية
        $this->actingAsAppUser($superAdmin);
        $this->get(route('change_requests.index'))
            ->assertStatus(200)
            ->assertDontSee($phoneCr->reference_code);

        // 3. الموارد البشرية تراه وتوافق عليه -> ينتقل إلى مدير النظام
        $this->actingAsAppUser($hrManager);
        $this->get(route('change_requests.index'))
            ->assertStatus(200)
            ->assertSee($phoneCr->reference_code);

        $this->post(route('change_requests.process', $phoneCr->request_id), [
            'action' => 'approved',
            'notes' => 'موافقة الموارد البشرية',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('777000111', $emp->fresh()->phone_number);

        // 4. الآن مدير النظام يراه ويوافق عليه نهائياً -> يتحدث الهاتف فعلياً
        $this->actingAsAppUser($superAdmin);
        $this->get(route('change_requests.index'))
            ->assertStatus(200)
            ->assertSee($phoneCr->reference_code);

        $this->post(route('change_requests.process', $phoneCr->request_id), [
            'action' => 'approved',
            'notes' => 'اعتماد نهائي',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('applied', $phoneCr->fresh()->status);
        $this->assertSame('777888777', $emp->fresh()->phone_number);
    }

    public function test_duplicate_modification_submissions_by_faculty_admin_produce_single_request(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(5));

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. موظف اختبار التكرار '.$suffix,
            'phone_number' => '771000111',
            'is_active_record' => false,
        ], 'academic');
        $retiredStatus = EmploymentStatus::where('status_code', 'RETIRED')->firstOrFail();
        EmploymentRecord::where('employee_id', $emp->employee_id)->update([
            'employment_status_id' => $retiredStatus->employment_status_id,
        ]);

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // إرسال نفس التعديل مرتين متتاليتين (محاكاة الإرسال المزدوج من نموذج تعديل البيانات الأساسية)
        $this->actingAsAppUser($facultyAdmin);
        $payload = [
            'full_name_ar' => 'د. موظف معدّل '.$suffix,
            'gender' => 'male',
            'phone_number' => '771000111',
        ];

        $this->put(route('employees.update.basic', $emp->employee_id), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->put(route('employees.update.basic', $emp->employee_id), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(
            1,
            ChangeRequest::where('employee_id', $emp->employee_id)
                ->where('requested_by_user_id', $facultyAdmin->user_id)
                ->whereIn('status', ['pending', 'in_review'])
                ->count()
        );

        // إرسال نفس طلب change_requests.store بترتيب مفاتيح مختلف في JSON لا يولّد تكراراً أيضاً
        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'proposed_changes_raw' => json_encode(['phone_number' => '779111222', 'notes' => 'ملاحظة أ']),
            'notes' => 'طلب تعديل أول',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('change_requests.store'), [
            'employee_id' => $emp->employee_id,
            'change_category' => 'personal_data',
            'target_table' => 'employees',
            'proposed_changes_raw' => json_encode(['notes' => 'ملاحظة أ', 'phone_number' => '779111222']),
            'notes' => 'طلب تعديل مكرر',
        ])->assertRedirect()->assertSessionHas('success');

        // طلبات مختلفة القيم تُنشأ بشكل منفصل (طلب basic + طلب store = 2 وليس 4)
        $this->assertSame(2, ChangeRequest::where('employee_id', $emp->employee_id)->count());

        // بعد اعتماد الشؤون الأكاديمية لمرحلة الجامعة (بما أن التقاعد لا يعزل الموظف عن فئته)، يصل الطلب إلى مدير النظام مرة واحدة فقط
        $acadApprover = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $basicCr = ChangeRequest::where('employee_id', $emp->employee_id)
            ->orderBy('submitted_at')
            ->firstOrFail();
        WorkflowService::processApproval($basicCr, $acadApprover, 'approved', 'university', 'اعتماد الشؤون الأكاديمية');

        // التحقق عند شاشة مدير النظام: طلب الاسم المعدّل يظهر مرة واحدة فقط
        $this->actingAsAppUser($superAdmin);
        $this->get(route('change_requests.index'))
            ->assertStatus(200)
            ->assertViewHas('requests', function ($reqs) use ($emp) {
                $basicMatches = $reqs->filter(function ($r) use ($emp) {
                    return $r->employee_id === $emp->employee_id
                        && isset($r->requested_values['full_name_ar']);
                });

                return $basicMatches->count() === 1;
            });

        // بعد اعتماد الطلب وإغلاقه يمكن رفع طلب جديد لاحقاً بنفس البيانات دون منع
        $openBasicCr = ChangeRequest::where('employee_id', $emp->employee_id)
            ->where('target_record_id', $emp->employee_id)
            ->firstOrFail();

        $this->post(route('change_requests.process', $openBasicCr->request_id), [
            'action' => 'approved',
            'notes' => 'اعتماد نهائي',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAsAppUser($facultyAdmin);
        $this->put(route('employees.update.basic', $emp->employee_id), [
            'full_name_ar' => 'د. موظف اختبار التكرار '.$suffix,
            'gender' => 'male',
            'phone_number' => '771000111',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(3, ChangeRequest::where('employee_id', $emp->employee_id)->count());
    }
}
