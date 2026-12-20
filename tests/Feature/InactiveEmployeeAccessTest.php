<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmploymentRecord;
use App\Models\QualificationLevel;
use App\Services\DashboardStatisticsService;
use App\Services\ReportMatrixService;
use App\Services\StatisticsService;
use App\Support\DashboardContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class InactiveEmployeeAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deactivating_a_user_blocks_login_and_revokes_an_existing_session(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $employee);
        $document = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => DocumentType::firstOrFail()->document_type_id,
            'document_title' => 'وثيقة تبقى نشطة بعد تعطيل الحساب',
            'is_active' => true,
        ]);
        $decision = EmployeeDecision::create([
            'decision_type_id' => DecisionType::firstOrFail()->decision_type_id,
            'decision_number' => 'ACTIVE-EMPLOYEE-'.strtoupper(bin2hex(random_bytes(4))),
            'issue_date' => now()->toDateString(),
            'is_valid' => true,
            'is_active' => true,
        ]);
        $decision->employees()->attach($employee->employee_id, ['is_primary' => true]);

        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'secret123',
        ])->assertRedirect();

        $this->assertSame((string) $user->user_id, (string) session('logged_user_id'));
        $existingSession = session()->all();

        $admin = $this->actingAsSuperAdmin();
        $this->deleteJson(route('users.destroy', $user->user_id))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertDatabaseHas('app_users', [
            'user_id' => $user->user_id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('employees', [
            'employee_id' => $employee->employee_id,
            'is_active' => true,
        ]);
        $this->assertTrue(Employee::visibleTo($admin)->whereKey($employee->employee_id)->exists());
        $this->assertTrue(Document::visibleTo($admin)->whereKey($document->document_id)->exists());
        $this->assertTrue(EmployeeDecision::visibleTo($admin)->whereKey($decision->decision_id)->exists());
        $this->assertTrue(Cache::has("user_session_invalid_before:{$user->user_id}"));
        $this->assertFalse(Cache::has("user_active_session:{$user->user_id}"));

        $this->withSession([])
            ->from(route('login'))
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'secret123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->withSession($existingSession)
            ->getJson(route('dashboard'))
            ->assertStatus(401);

        $this->assertNull(session('logged_user_id'));
    }

    public function test_deactivating_an_employee_keeps_its_user_active_and_hides_all_owned_records(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            $employee,
            'all',
            ['ai_assistant.view', 'dashboard.view', 'employees.view', 'archive.view', 'decisions.view', 'reports.view', 'users.view']
        );
        $dashboardBefore = app(DashboardStatisticsService::class)
            ->buildAdminDashboardPayload(DashboardContext::fromUser($user));
        $userModuleBefore = collect($dashboardBefore['modulePanels'])->firstWhere('key', 'users_roles');
        $activeUserCountBefore = $userModuleBefore['expandedCards'][0]['secondaryValue'];
        $qualification = EmployeeQualification::create([
            'employee_id' => $employee->employee_id,
            'qualification_level_id' => QualificationLevel::firstOrFail()->qualification_level_id,
            'graduation_date' => '2010-06-01',
        ]);
        $document = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => DocumentType::firstOrFail()->document_type_id,
            'document_title' => 'وثيقة موظف الاختبار',
            'qualification_id' => $qualification->qualification_id,
            'is_active' => true,
        ]);
        $documentVersion = DocumentVersion::create([
            'document_id' => $document->document_id,
            'version_number' => 1,
            'storage_key' => 'inactive-employee/test.pdf',
            'original_file_name' => 'inactive-employee.pdf',
        ]);
        $decision = EmployeeDecision::create([
            'decision_type_id' => DecisionType::firstOrFail()->decision_type_id,
            'decision_number' => 'INACTIVE-'.strtoupper(bin2hex(random_bytes(4))),
            'issue_date' => now()->toDateString(),
            'is_valid' => true,
            'is_active' => true,
        ]);
        $decision->employees()->attach($employee->employee_id, ['is_primary' => true]);
        $changeRequest = ChangeRequest::create([
            'employee_id' => $employee->employee_id,
            'requested_by_user_id' => $user->user_id,
            'requested_values' => ['notes' => 'طلب تغيير اختباري'],
        ]);
        $employmentRecord = EmploymentRecord::where('employee_id', $employee->employee_id)->firstOrFail();

        $this->assertTrue(Employee::visibleTo($user)->whereKey($employee->employee_id)->exists());
        $this->assertTrue(Document::visibleTo($user)->whereKey($document->document_id)->exists());
        $this->assertTrue(EmployeeDecision::visibleTo($user)->whereKey($decision->decision_id)->exists());
        $this->assertTrue(ChangeRequest::visibleTo($user)->whereKey($changeRequest->request_id)->exists());

        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'secret123',
        ])->assertRedirect();
        $existingSession = session()->all();

        $this->actingAsSuperAdmin();
        $this->deleteJson(route('employees.destroy', $employee->employee_id))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertDatabaseHas('employees', [
            'employee_id' => $employee->employee_id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('app_users', [
            'user_id' => $user->user_id,
            'is_active' => true,
        ]);
        $this->assertFalse(Cache::has("user_session_invalid_before:{$user->user_id}"));
        $activeUser = $user->fresh()->load(['roles.permissions', 'directPermissions']);
        $employee->refresh();

        $this->assertTrue($activeUser->canAuthenticate());
        $this->assertTrue(AppUser::whereKey($activeUser->user_id)->exists());
        $dashboardAfter = app(DashboardStatisticsService::class)
            ->buildAdminDashboardPayload(DashboardContext::fromUser($activeUser));
        $userModuleAfter = collect($dashboardAfter['modulePanels'])->firstWhere('key', 'users_roles');
        $this->assertSame($activeUserCountBefore, $userModuleAfter['expandedCards'][0]['secondaryValue']);
        $this->assertFalse($activeUser->canAccessEmployee($employee));
        $this->assertFalse(Employee::visibleTo($activeUser)->whereKey($employee->employee_id)->exists());
        $this->assertFalse(Document::visibleTo($activeUser)->whereKey($document->document_id)->exists());
        $this->assertFalse(EmployeeDecision::visibleTo($activeUser)->whereKey($decision->decision_id)->exists());
        $this->assertFalse(ChangeRequest::visibleTo($activeUser)->whereKey($changeRequest->request_id)->exists());
        $this->assertFalse(DocumentVersion::whereKey($documentVersion->document_version_id)->exists());
        $this->assertFalse(EmployeeQualification::whereKey($qualification->qualification_id)->exists());
        $this->assertFalse(EmploymentRecord::whereKey($employmentRecord->employment_record_id)->exists());
        $this->assertFalse(Gate::forUser($activeUser)->allows('view', $employee));

        $admin = $this->actingAsSuperAdmin();
        $this->get(route('users.index', ['search' => $user->username]))
            ->assertOk()
            ->assertSee($user->username);

        $this->withSession($existingSession)
            ->get(route('dashboard'))
            ->assertOk();
        $this->withSession($existingSession)
            ->get(route('employees.show', $employee->employee_id))
            ->assertNotFound();
        $this->withSession($existingSession)
            ->get(route('archive.index'))
            ->assertDontSee($document->document_title);
        $this->withSession($existingSession)
            ->get(route('decisions.index'))
            ->assertDontSee($decision->decision_number);
        $this->withSession($existingSession)
            ->getJson(route('employees.search', ['q' => $employee->employee_number]))
            ->assertExactJson([]);

        $this->withSession([])
            ->from(route('login'))
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'secret123',
            ])
            ->assertRedirect(route('dashboard'));

        Cache::forget("user_session_invalid_before:{$user->user_id}");
        Cache::forget("user_session_invalid_reason:{$user->user_id}");
        $this->actingAsAppUser($activeUser);
        $this->get(route('employees.show', $employee->employee_id))->assertNotFound();

        config(['services.ai.secret' => 'test-ai-secret']);
        $this->withHeaders([
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $activeUser->user_id,
        ])->getJson('/api/internal/ai/employees/search?query='.urlencode($employee->employee_number))
            ->assertOk()
            ->assertJsonPath('total_matched', 0);
    }

    public function test_bulk_employee_deactivation_keeps_linked_user_and_contract_active(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');
        $user = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            $employee,
            'all',
            ['dashboard.view', 'employees.view']
        );
        $contract = ContractorContract::where('employee_id', $employee->employee_id)->firstOrFail();

        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'secret123',
        ])->assertRedirect();
        $existingSession = session()->all();

        $this->actingAsSuperAdmin();
        $this->postJson(route('employees.bulk_status'), [
            'employee_ids' => [$employee->employee_id],
            'action' => 'archive',
        ])->assertOk();

        $this->assertDatabaseHas('app_users', [
            'user_id' => $user->user_id,
            'is_active' => true,
        ]);
        $this->assertTrue($user->fresh()->canAuthenticate());
        $this->assertFalse(ContractorContract::whereKey($contract->contract_id)->exists());
        $this->withSession($existingSession)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_deactivating_an_employee_does_not_disable_a_linked_super_admin_account(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $superAdmin = $this->createScopedUser('system', 'SUPER_ADMIN', null, $employee);

        $this->actingAsSuperAdmin();
        $this->deleteJson(route('employees.destroy', $employee->employee_id))->assertOk();

        $this->assertDatabaseHas('app_users', [
            'user_id' => $superAdmin->user_id,
            'is_active' => true,
        ]);
        $this->assertTrue($superAdmin->fresh()->canAuthenticate());
    }

    public function test_inactive_employee_and_related_data_are_excluded_from_manager_and_ai_results(): void
    {
        $org = $this->createOrgHierarchy();
        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'hourly');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $manager = $this->createScopedUser(
            'faculty',
            'FACULTY_ADMIN',
            $org['facultyA']->organizational_unit_id,
            null,
            'all',
            ['ai_assistant.view', 'reports.view', 'employees.view', 'archive.view', 'decisions.view']
        );

        $document = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => DocumentType::firstOrFail()->document_type_id,
            'document_title' => 'وثيقة معطلة '.strtoupper(bin2hex(random_bytes(4))),
            'is_active' => true,
        ]);
        $decision = EmployeeDecision::create([
            'decision_type_id' => DecisionType::firstOrFail()->decision_type_id,
            'decision_number' => 'INACTIVE-'.strtoupper(bin2hex(random_bytes(4))),
            'issue_date' => now()->toDateString(),
            'is_valid' => true,
            'is_active' => true,
        ]);
        $decision->employees()->attach($employee->employee_id, ['is_primary' => true]);

        $filters = [
            'scope_unit_ids' => null,
            'allowed_staff_types' => ['all'],
            'data_domain' => 'all',
            'can_view_confidential' => true,
        ];
        $statistics = app(StatisticsService::class);
        $reports = app(ReportMatrixService::class);
        $employeeCountBefore = $statistics->getDashboardMetrics($filters, true)['totalEmployees'];
        $decisionCountBefore = $reports->getLegalAffairsStar1(null, null, ['all'], 'all', true)['totalStaff'];
        $documentCountBefore = $reports->getArchiveOfficerStar1(null, null, ['all'], 'all', true)['totalStaff'];

        config(['services.ai.secret' => 'test-ai-secret']);
        $aiHeaders = [
            'X-AI-Internal-Secret' => 'test-ai-secret',
            'X-AI-User-Id' => (string) $manager->user_id,
        ];
        $aiCountBefore = $this->withHeaders($aiHeaders)
            ->getJson('/api/internal/ai/summary')
            ->assertOk()
            ->json('total_employees');

        $this->actingAsSuperAdmin();
        $this->deleteJson(route('employees.destroy', $employee->employee_id))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->actingAsAppUser($manager);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('حسابات معطلة');
        $this->getJson(route('employees.search', ['q' => $employee->full_name_ar]))
            ->assertOk()
            ->assertExactJson([]);
        $this->get(route('archive.index'))
            ->assertOk()
            ->assertDontSee($document->document_title);
        $this->get(route('decisions.index'))
            ->assertOk()
            ->assertDontSee($decision->decision_number);

        $this->assertFalse(Employee::visibleTo($manager)->whereKey($employee->employee_id)->exists());
        $this->assertFalse(Document::visibleTo($manager)->whereKey($document->document_id)->exists());
        $this->assertFalse(EmployeeDecision::visibleTo($manager)->whereKey($decision->decision_id)->exists());
        $this->assertFalse(ContractorContract::where('employee_id', $employee->employee_id)->exists());
        $this->assertSame($employeeCountBefore - 1, $statistics->getDashboardMetrics($filters, true)['totalEmployees']);
        $this->assertSame($decisionCountBefore - 1, $reports->getLegalAffairsStar1(null, null, ['all'], 'all', true)['totalStaff']);
        $this->assertSame($documentCountBefore - 1, $reports->getArchiveOfficerStar1(null, null, ['all'], 'all', true)['totalStaff']);

        $this->withHeaders($aiHeaders)
            ->getJson('/api/internal/ai/summary')
            ->assertOk()
            ->assertJsonPath('total_employees', $aiCountBefore - 1);
    }
}
