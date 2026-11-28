<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\AdministrativeStaff;
use App\Models\ChangeRequestApproval;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Models\Specialization;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseCompatibilityFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_workflow_submission_validates_target_table_ownership_and_json(): void
    {
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['staff_type' => 'administrative']);
        $empB = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $unitB = EmployeeUnitAssignment::where('employee_id', $empB->employee_id)->firstOrFail();

        $admin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($admin);

        // 1. JSON غير صالح في proposed_changes_raw يُرفض بدلاً من تحويله لملاحظات
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'other',
            'target_table' => 'employees',
            'proposed_changes_raw' => '{invalid-json',
            'notes' => 'تجربة',
        ])->assertSessionHasErrors('requested_values');

        // 2. رفض رتبة علمية لكادر إداري غير أكاديمي
        AdministrativeStaff::firstOrCreate(['employee_id' => $empA->employee_id]);
        $empA->academicStaff()?->delete();
        $empA->refresh();
        $rank = AcademicRank::first() ?? AcademicRank::create(['rank_code' => 'PROF-TST', 'rank_name_ar' => 'أستاذ اختبار', 'rank_order' => 1]);

        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'rank_data',
            'target_table' => 'academic_rank_histories',
            'requested_values' => ['academic_rank_id' => $rank->academic_rank_id],
        ])->assertSessionHasErrors('target_table');

        // 3. رفض target_record_id يخص موظفاً آخر
        $this->post(route('change_requests.store'), [
            'employee_id' => $empA->employee_id,
            'change_category' => 'unit_data',
            'target_table' => 'employee_organizational_units',
            'target_record_id' => $unitB->unit_assignment_id,
            'requested_values' => ['organizational_unit_id' => $org['deptA2']->organizational_unit_id],
        ])->assertSessionHasErrors('target_record_id');
    }

    public function test_workflow_approval_rolls_back_on_apply_failure_and_handles_primary_unit_creation(): void
    {
        $org = $this->createOrgHierarchy();
        $emp1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['national_id' => 'NAT-DUP-100']);
        $emp2 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['national_id' => 'NAT-DUP-200']);

        $requester = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $approver = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');

        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN');

        // طلب يحتوي على رقم وطني مكرر سيفشل عند التطبيق في PostgreSQL عند الاعتماد النهائي
        $crFail = WorkflowService::submitChangeRequest(
            $requester,
            $emp2,
            'personal_data',
            ['national_id' => 'NAT-DUP-100'],
            'employees',
            $emp2->employee_id
        );

        // موافقة مبدئية من الجامعة
        $this->actingAsAppUser($approver);
        $this->post(route('change_requests.process', $crFail->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'digital_signature' => 'UnivSig',
        ])->assertSessionHas('success');
        $this->assertSame('in_review', $crFail->fresh()->status);

        // محاولة الاعتماد النهائي من مدير النظام تفشل بسبب تكرار الرقم الوطني ويتم التراجع
        $this->actingAsAppUser($superAdmin);
        $this->post(route('change_requests.process', $crFail->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'digital_signature' => 'AdminSig',
        ])->assertSessionHas('error');

        $this->assertSame('in_review', $crFail->fresh()->status);

        // إنشاء سجل وحدة جديدة عبر سير العمل بدون إرسال is_primary_unit يغلق الوحدة السابقة ويطبق بنجاح
        $crUnit = WorkflowService::submitChangeRequest(
            $requester,
            $emp1,
            'unit_data',
            ['organizational_unit_id' => $org['deptA2']->organizational_unit_id],
            'employee_organizational_units'
        );

        $this->actingAsAppUser($approver);
        $this->post(route('change_requests.process', $crUnit->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'digital_signature' => 'UnivSig',
        ])->assertSessionHas('success');
        $this->assertSame('in_review', $crUnit->fresh()->status);

        $this->actingAsAppUser($superAdmin);
        $this->post(route('change_requests.process', $crUnit->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'digital_signature' => 'AdminSig',
        ])->assertSessionHas('success');

        $this->assertSame('applied', $crUnit->fresh()->status);
        $this->assertSame(
            1,
            EmployeeUnitAssignment::where('employee_id', $emp1->employee_id)
                ->where('is_primary_unit', true)
                ->whereNull('end_date')
                ->count()
        );
    }

    public function test_quick_add_and_master_data_constraints(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        // QuickAdd بالحقول المتوافقة + رفض الكود المكرر بأحرف صغيرة
        $this->postJson(route('quick.add.unit'), [
            'unit_name_ar' => 'قسم الاختبار السريع',
            'unit_code' => 'qadd_01',
            'unit_type' => 'department',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->postJson(route('quick.add.unit'), [
            'unit_name_ar' => 'قسم مكرر',
            'unit_code' => 'QADD_01',
            'unit_type' => 'department',
        ])->assertStatus(422);

        // منع الحلقات غير المباشرة في الوحدات التنظيمية (A -> B -> A)
        $uA = OrganizationalUnit::create(['unit_code' => 'CYC-A', 'unit_name_ar' => 'وحدة أ', 'unit_type' => 'faculty', 'is_active' => true]);
        $uB = OrganizationalUnit::create(['unit_code' => 'CYC-B', 'unit_name_ar' => 'وحدة ب', 'unit_type' => 'department', 'parent_unit_id' => $uA->organizational_unit_id, 'is_active' => true]);

        $this->put(route('master_data.units.update', $uA->organizational_unit_id), [
            'unit_name_ar' => 'وحدة أ',
            'unit_code' => 'CYC-A',
            'unit_type' => 'faculty',
            'parent_unit_id' => $uB->organizational_unit_id,
        ])->assertSessionHasErrors('parent_unit_id');

        // منع تكرار التخصص عند التحديث
        $sp1 = Specialization::create(['specialization_name_ar' => 'تخصص أول', 'specialization_type' => 'general']);
        $sp2 = Specialization::create(['specialization_name_ar' => 'تخصص ثان', 'specialization_type' => 'general']);

        $this->put(route('master_data.specializations.update', $sp2->specialization_id), [
            'specialization_name_ar' => $sp1->specialization_name_ar,
            'specialization_type' => 'general',
        ])->assertSessionHasErrors('specialization_name_ar');
    }

    public function test_archive_decisions_users_and_uuid_route_guards(): void
    {
        Storage::fake('local');
        $org = $this->createOrgHierarchy();
        $empA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $empB = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $docType = DocumentType::first() ?? DocumentType::create(['type_code' => 'DT-TST', 'type_name_ar' => 'وثيقة اختبار', 'applies_to' => 'employee', 'is_active' => true]);
        $decTypeEnd = DecisionType::create(['type_code' => 'DEC-END', 'type_name_ar' => 'إجازة محددة', 'requires_end_date' => true, 'is_active' => true]);

        $decB = EmployeeDecision::create([
            'employee_id' => $empB->employee_id,
            'decision_type_id' => $decTypeEnd->decision_type_id,
            'decision_number' => 'DEC-B-1',
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
            'effective_end_date' => now()->addMonth()->toDateString(),
            'is_valid' => true,
        ]);

        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        // 1. ArchiveController::storeDirect يرفض ربط قرار موظف آخر
        $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n%Test");
        $this->post(route('archive.store'), [
            'employee_id' => $empA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة بربط خاطئ',
            'decision_id' => $decB->decision_id,
            'document_file' => $pdf,
        ])->assertSessionHasErrors('decision_id');

        // 2. DecisionController يلزم effective_end_date عند requires_end_date = true
        $this->post(route('decisions.store'), [
            'employee_id' => $empA->employee_id,
            'decision_type_id' => $decTypeEnd->decision_type_id,
            'decision_number' => 'DEC-A-1',
            'issue_date' => now()->toDateString(),
            'effective_start_date' => now()->toDateString(),
        ])->assertSessionHasErrors('effective_end_date');

        // 3. UserController يلزم scope_unit_id لمسؤول الكلية
        $this->post(route('users.store'), [
            'username' => 'fac.nounit.'.Str::random(4),
            'password' => 'Pass12345',
            'scope_level' => 'faculty',
            'role_ids' => [$admin->roles->first()->role_id],
        ])->assertSessionHasErrors('scope_unit_id');

        // 4. المسارات ترفض UUID غير صالح بـ 404 بدل خطأ SQL 500
        $this->get('/employees/not-a-valid-uuid')->assertStatus(404);
    }
}
