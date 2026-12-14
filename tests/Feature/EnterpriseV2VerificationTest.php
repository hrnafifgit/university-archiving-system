<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseV2VerificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scoped_rbac_enforces_strict_isolation_across_self_dept_faculty_and_university(): void
    {
        Storage::fake('local');

        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();

        $empA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'موظف قسم أ1', 'gender' => 'male']);
        $empA2 = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, ['full_name_ar' => 'موظف قسم أ2', 'gender' => 'female']);
        $empB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, ['full_name_ar' => 'موظف كلية ب', 'gender' => 'female']);

        $secretDocB1 = Document::create([
            'employee_id' => $empB1->employee_id,
            'document_type_id' => $lookups['docType']->document_type_id,
            'document_title' => 'مستند سري كلية ب',
            'auto_link_number' => 'SEC-B1-'.Str::random(4),
            'is_confidential' => true,
        ]);

        $decB1 = EmployeeDecision::create([
            'employee_id' => $empB1->employee_id,
            'decision_type_id' => $lookups['decType']->decision_type_id,
            'decision_number' => 'DEC-B1-001',
            'issue_date' => '2026-01-01',
            'effective_start_date' => '2026-01-01',
            'is_valid' => true,
            'created_at' => now(),
        ]);

        // 1. EMPLOYEE_SELF: محصور في ملفه فقط ولا يصل لدليل الموظفين أو ملفات زملائه
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA1);
        $this->actingAsAppUser($selfUser);

        $this->get(route('dashboard'))->assertStatus(200)->assertSee($empA1->full_name_ar);
        $this->get(route('employees.index'))->assertRedirect(route('profile.self'));
        $this->get(route('employees.show', $empA1->employee_id))->assertStatus(200);
        $this->get(route('employees.show', $empA2->employee_id))->assertStatus(403);
        $this->getJson(route('employees.create'))->assertStatus(403);
        $this->get(route('employees.create'))->assertRedirect(route('dashboard'));
        $this->getJson(route('users.index'))->assertStatus(403);
        $this->get(route('archive.index'))->assertStatus(200)->assertDontSee($secretDocB1->document_title);
        $this->getJson(route('reports.index'))->assertStatus(403);
        $this->get(route('reports.index'))->assertRedirect(route('dashboard'));

        // 2. نطاق القسم (department): يرى موظف قسمه فقط، ولا يرى القسم الثاني بنفس الكلية ولا الكلية الأخرى
        $deptAdmin = $this->createScopedUser('department', 'FACULTY_ADMIN', $org['deptA1']->organizational_unit_id);
        $this->actingAsAppUser($deptAdmin);

        $this->get(route('employees.index'))->assertStatus(200)
            ->assertSee($empA1->full_name_ar)
            ->assertDontSee($empA2->full_name_ar)
            ->assertDontSee($empB1->full_name_ar);

        // 3. FACULTY_ADMIN: يرى جميع أقسام كليته فقط، ولا يرى ولا ينقل لكليات أخرى
        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $this->get(route('employees.index'))->assertStatus(200)
            ->assertSee($empA1->full_name_ar)
            ->assertSee($empA2->full_name_ar)
            ->assertDontSee($empB1->full_name_ar);

        $this->get(route('employees.show', $empB1->employee_id))->assertStatus(403);
        $this->get(route('decisions.index'))->assertStatus(200)->assertDontSee($decB1->decision_number);
        $this->get(route('archive.index'))->assertStatus(200)->assertDontSee($secretDocB1->document_title);
        $this->getJson(route('users.index'))->assertStatus(403);
        $this->getJson(route('master_data.index'))->assertStatus(403);

        $this->post(route('employees.store'), [
            'full_name_ar' => 'موظف خارج النطاق',
            'gender' => 'male',
            'staff_type' => 'academic',
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'employment_status_id' => $lookups['status']->employment_status_id,
            'start_date' => '2026-01-01',
        ])->assertSessionHasErrors('organizational_unit_id');

        // 4. الشؤون الأكاديمية على مستوى الجامعة: تشمل كليات الجامعة كافة للأكاديميين ولا تملك صلاحية manage_users
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($univAdmin);
        $this->get(route('employees.index', ['search' => $empB1->full_name_ar]))->assertStatus(200)->assertSee($empB1->full_name_ar);
        $this->getJson(route('users.index'))->assertStatus(403);
    }

    public function test_change_request_workflow_whitelist_and_multi_level_approvals(): void
    {
        $org = $this->createOrgHierarchy();
        $empA1 = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['phone_number' => '770000000']);
        $empB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id);

        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $empA1, 'all', ['change_requests.create']);
        $facultyAdminA = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $facultyAdminB = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyB']->organizational_unit_id);
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');

        $this->actingAsAppUser($selfUser);
        $this->post(route('change_requests.store'), [
            'employee_id' => $empB1->employee_id,
            'proposed_changes_raw' => json_encode(['phone_number' => '779999999']),
        ])->assertStatus(403);
        $this->assertDatabaseMissing('change_requests', ['employee_id' => $empB1->employee_id]);

        $this->post(route('change_requests.store'), [
            'employee_id' => $empA1->employee_id,
            'target_table' => 'employees',
            'proposed_changes_raw' => json_encode([
                'phone_number' => '771112223',
                'employee_id' => (string) Str::uuid(),
            ]),
            'notes' => 'تحديث رقم التواصل الشخصي',
        ])->assertRedirect();

        $req = ChangeRequest::where('employee_id', $empA1->employee_id)->latest('submitted_at')->firstOrFail();
        $this->assertEquals('pending', $req->status);
        $this->assertEquals('770000000', $empA1->fresh()->phone_number);

        $this->actingAsAppUser($facultyAdminB);
        $this->post(route('change_requests.process', $req->request_id), [
            'action' => 'approved',
            'approval_level' => 'faculty',
        ])->assertStatus(403);

        $this->actingAsAppUser($facultyAdminA);
        $this->post(route('change_requests.process', $req->request_id), [
            'action' => 'approved',
            'approval_level' => 'faculty',
        ])->assertRedirect();
        $this->assertEquals('in_review', $req->fresh()->status);

        $this->actingAsAppUser($univAdmin);
        $this->post(route('change_requests.process', $req->request_id), [
            'action' => 'approved',
            'approval_level' => 'university',
        ])->assertRedirect();
        $this->assertEquals('in_review', $req->fresh()->status);

        // الاعتماد النهائي الإلزامي من مدير النظام admin
        $this->actingAsSuperAdmin();
        $this->post(route('change_requests.process', $req->request_id), [
            'action' => 'approved',
            'approval_level' => 'system',
        ])->assertRedirect();

        $req->refresh();
        $empA1->refresh();
        $this->assertEquals('applied', $req->status);
        $this->assertEquals('771112223', $empA1->phone_number);
        $this->assertTrue($empA1->is_active_record);
        $this->assertCount(3, $req->approvals);
    }

    public function test_reports_render_and_export_correctly_without_dummy_fallbacks(): void
    {
        $org = $this->createOrgHierarchy();
        $empMale = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'د. فؤاد الذكر', 'gender' => 'male']);
        $empFemale = $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, ['full_name_ar' => 'د. سلمى الأنثى', 'gender' => 'female']);

        $this->actingAsSuperAdmin();

        $respIndividual = $this->get(route('reports.index', [
            'type' => 'individual',
            'employee_id' => $empFemale->employee_id,
            'search_emp' => $empFemale->full_name_ar,
            'print' => 1,
        ]));
        $respIndividual->assertStatus(200)->assertSee($empFemale->full_name_ar);

        $respRosterMale = $this->get(route('reports.index', [
            'type' => 'roster_19',
            'gender' => 'male',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'print' => 1,
        ]));
        $respRosterMale->assertStatus(200)->assertSee($empMale->full_name_ar)->assertDontSee($empFemale->full_name_ar);

        $respRosterFemale = $this->get(route('reports.index', [
            'type' => 'roster_19',
            'gender' => 'female',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'print' => 1,
        ]));
        $respRosterFemale->assertStatus(200)->assertSee($empFemale->full_name_ar)->assertDontSee($empMale->full_name_ar);

        foreach (['star1', 'eh1', 'eh2', 'eh3', 'eh4', 'eh5', 'eh6', 'eh7', 'eh8'] as $matrix) {
            $this->get(route('reports.index', ['type' => 'matrices', 'matrix' => $matrix]))->assertStatus(200);
        }

        $this->get(route('reports.index', [
            'type' => 'custom_builder',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'print' => 1,
        ]))
            ->assertStatus(200)
            ->assertSee($empFemale->full_name_ar);

        $exportResponse = $this->get(route('reports.export', [
            'type' => 'roster_19',
            'faculty_id' => $org['facultyA']->organizational_unit_id,
            'format' => 'csv',
        ]));
        $exportResponse->assertStatus(200);
        $csvContent = $exportResponse->streamedContent();
        $this->assertStringContainsString($empMale->full_name_ar, $csvContent);
        $this->assertStringContainsString($empFemale->full_name_ar, $csvContent);
        $this->assertStringContainsString('مثبت', $csvContent);
        $expectedPayrollStatus = (string) $empFemale->payrollRecords()->with('payrollStatus')->first()?->payrollStatus?->status_name_ar;
        $this->assertNotSame('', $expectedPayrollStatus);
        $this->assertStringContainsString($expectedPayrollStatus, $csvContent);

        $this->assertFalse(Route::has('reports.matrix.export'));
        $this->assertFalse(Route::has('employees.export'));
    }

    public function test_auth_login_registration_users_and_audit_logs_work_end_to_end(): void
    {
        $org = $this->createOrgHierarchy();
        $suffix = Str::lower(Str::random(6));

        $regResp = $this->post(route('register.post'), [
            'full_name_ar' => 'د. مسجل جديد '.$suffix,
            'username' => 'reg_user_'.$suffix,
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
            'staff_type' => 'academic',
            'employee_number' => 'REG-'.strtoupper($suffix),
            'national_id' => 'NAT-REG-'.strtoupper($suffix),
            'phone_number' => '773334445',
            'gender' => 'male',
            'organizational_unit_id' => $org['deptA1']->organizational_unit_id,
        ]);
        $regResp->assertRedirect(route('login'));
        $this->assertNull(session('logged_user_id'));

        // لا يُسمح بتسجيل الدخول قبل تفعيل الحساب واعتماده من إدارة النظام
        $this->post(route('login.post'), [
            'username' => 'reg_user_'.$suffix,
            'password' => 'Pass1234',
        ])->assertSessionHas('error');
        $this->assertNull(session('logged_user_id'));

        // مدير النظام يراجع ويفعل الحساب المسجل
        $registeredUser = AppUser::where('username', 'reg_user_'.$suffix)->firstOrFail();
        $this->assertFalse((bool) $registeredUser->is_active);
        $this->actingAsSuperAdmin();
        $this->post(route('users.toggle', $registeredUser->user_id))->assertRedirect();
        $this->assertTrue((bool) $registeredUser->fresh()->is_active);
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.post'), [
            'username' => 'reg_user_'.$suffix,
            'password' => 'Pass1234',
        ])->assertRedirect(route('dashboard'));
        $this->assertNotNull(session('logged_user_id'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertNull(session('logged_user_id'));

        $this->post(route('login.post'), [
            'username' => 'reg_user_'.$suffix,
            'password' => 'Pass1234',
        ])->assertRedirect(route('dashboard'));

        $this->actingAsSuperAdmin();
        $this->get(route('users.index'))->assertStatus(200)->assertSee('reg_user_'.$suffix);
        $this->get(route('audit_logs.index'))->assertStatus(200);
        $this->assertTrue(AuditLog::count() > 0);
    }
}
