<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3AccreditationWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_college_data_entry_creates_pending_employee_and_routes_through_competent_authority_to_final_approval(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::upper(Str::random(4));

        // 1. مسؤول الكلية (FACULTY_ADMIN) يفتح ملف أكاديمي جديد بحالة pending -> يُنشأ بانتظار الاعتماد + طلب اعتماد تلقائي للشؤون الأكاديمية
        $collegeEntryUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($collegeEntryUser);

        $targetName = 'د. مرشح اعتماد '.$suffix;
        $this->post(route('employees.store'), [
            'full_name_ar' => $targetName,
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        // الإنشاء المؤجل: لا يُنشأ صف في employees قبل الاعتماد النهائي
        $this->assertNull(Employee::where('full_name_ar', $targetName)->first());

        $accreditationReq = ChangeRequest::whereNull('employee_id')
            ->where('request_type', 'accreditation')
            ->where('target_table', 'employees')
            ->latest('submitted_at')
            ->firstOrFail();
        $this->assertSame('academic_affairs', $accreditationReq->competent_authority);
        $this->assertSame('pending', $accreditationReq->status);

        // 2. الشؤون الأكاديمية تراجع وتؤكد الطلب (مستوى جامعة) -> يتحول الطلب إلى in_review (لا يزال مؤجل الإنشاء)
        $acadRole = AppRole::where('role_code', 'ACADEMIC_AFFAIRS_MANAGER')->firstOrFail();
        $acadManager = AppUser::create([
            'username' => 'acad_rev_'.Str::lower($suffix),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'university',
            'data_domain' => 'academic',
        ]);
        $acadManager->roles()->sync([$acadRole->role_id]);
        $this->actingAsAppUser($acadManager);

        $this->post(route('change_requests.process', $accreditationReq->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
            'notes' => 'تمت المراجعة والتأكيد من الشؤون الأكاديمية',
        ])->assertRedirect();

        $this->assertSame('in_review', $accreditationReq->fresh()->status);
        $this->assertNull(Employee::where('full_name_ar', $targetName)->first());

        // 3. إدارة النظام (Super Admin) تعتمد الإدراج الرسمي النهائي -> applied + إنشاء الموظف وربطه بالطلب
        $superAdmin = $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $accreditationReq->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'notes' => 'اعتماد الإدراج الرسمي',
        ])->assertRedirect();

        $freshReq = $accreditationReq->fresh();
        $this->assertSame('applied', $freshReq->status);
        $employee = Employee::where('full_name_ar', $targetName)->firstOrFail();
        $this->assertSame($employee->employee_id, $freshReq->employee_id);

        // التحقق من واجهة شاشة طلبات الاعتماد والتعديل وطباعتها
        $this->get(route('change_requests.index', ['request_type' => 'accreditation', 'competent_authority' => 'academic_affairs']))
            ->assertStatus(200)
            ->assertSee($targetName);

        $this->get(route('change_requests.print', $accreditationReq->request_id))
            ->assertStatus(200)
            ->assertSee('طلب اعتماد كادر جديد')
            ->assertSee('الشؤون الأكاديمية');
    }
}
