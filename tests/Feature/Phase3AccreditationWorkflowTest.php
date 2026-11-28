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

        $this->post(route('employees.store'), [
            'full_name_ar' => 'د. مرشح اعتماد '.$suffix,
            'gender' => 'male',
            'staff_type' => 'academic',
            'approval_status' => 'pending',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ])->assertRedirect();

        $employee = Employee::where('full_name_ar', 'د. مرشح اعتماد '.$suffix)->firstOrFail();
        $this->assertSame('pending', $employee->approval_status);

        $accreditationReq = ChangeRequest::where('employee_id', $employee->employee_id)
            ->where('request_type', 'accreditation')
            ->firstOrFail();
        $this->assertSame('academic_affairs', $accreditationReq->competent_authority);
        $this->assertSame('college_office', $accreditationReq->request_channel);
        $this->assertSame('pending', $accreditationReq->status);

        // 2. الشؤون الأكاديمية تراجع وتؤكد الطلب (مستوى جامعة) -> يتحول الموظف إلى under_review والطلب إلى in_review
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
        $this->assertSame('under_review', $employee->fresh()->approval_status);

        // 3. إدارة النظام (Super Admin) تعتمد الإدراج الرسمي النهائي -> applied + approved
        $superAdmin = $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $accreditationReq->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
            'notes' => 'اعتماد الإدراج الرسمي',
        ])->assertRedirect();

        $this->assertSame('applied', $accreditationReq->fresh()->status);
        $this->assertSame('approved', $employee->fresh()->approval_status);

        // التحقق من واجهة شاشة طلبات الاعتماد والتعديل وطباعتها
        $this->get(route('change_requests.index', ['request_type' => 'accreditation', 'competent_authority' => 'academic_affairs']))
            ->assertStatus(200)
            ->assertSee('د. مرشح اعتماد '.$suffix);

        $this->get(route('change_requests.print', $accreditationReq->request_id))
            ->assertStatus(200)
            ->assertSee('طلب اعتماد كادر جديد')
            ->assertSee('الشؤون الأكاديمية');

        // 4. التحقق من واجهة API v1 للطلبات بالحقول الجديدة
        $token = $this->postJson('/api/v1/auth/token', [
            'username' => $collegeEntryUser->username,
            'password' => 'secret123',
            'abilities' => 'read,write',
        ])->assertStatus(201)->json('token');

        $this->withToken($token)
            ->postJson('/api/v1/change-requests', [
                'employee_id' => $employee->employee_id,
                'request_type' => 'modification',
                'change_category' => 'personal_data',
                'competent_authority' => 'academic_affairs',
                'request_channel' => 'phone',
                'target_table' => 'employees',
                'requested_values' => ['phone_number' => '777888999'],
                'notes' => 'تحديث رقم الهاتف بناء على اتصال هاتفي',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.request_type', 'modification')
            ->assertJsonPath('data.competent_authority', 'academic_affairs')
            ->assertJsonPath('data.request_channel', 'phone');
    }
}
