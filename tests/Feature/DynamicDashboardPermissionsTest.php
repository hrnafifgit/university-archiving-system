<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DynamicDashboardPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private function createCustomRoleUser(
        array $permissionCodes,
        string $scopeLevel,
        ?string $scopeUnitId,
        array $allowedStaffTypes = ['all'],
        string $dataDomain = 'all',
        ?string $employeeId = null,
    ): AppUser {
        $role = AppRole::create([
            'role_code' => 'DYN_DASH_'.Str::upper(Str::random(8)),
            'role_name' => 'دور لوحة ديناميكي '.Str::random(8),
            'default_scope_level' => $scopeLevel === 'system' ? 'university' : $scopeLevel,
            'default_scope_unit_id' => $scopeUnitId,
            'allowed_staff_types' => $allowedStaffTypes,
        ]);

        $permIds = AppPermission::whereIn('permission_code', $permissionCodes)
            ->pluck('permission_id')
            ->all();
        $role->permissions()->sync($permIds);

        $user = AppUser::create([
            'username' => 'dyn_'.Str::lower(Str::random(8)),
            'password_hash' => Hash::make('Secret123!'),
            'is_active' => true,
            'scope_level' => $scopeLevel,
            'scope_unit_id' => $scopeUnitId,
            'data_domain' => $dataDomain,
            'allowed_staff_types' => $allowedStaffTypes,
            'employee_id' => $employeeId,
        ]);
        $user->roles()->sync([$role->role_id]);

        return $user->fresh(['roles.permissions', 'directPermissions']);
    }

    public function test_archive_only_user_sees_expanded_archive_cards_and_excludes_confidential_and_other_scopes(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $admA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $acadB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $docType = DocumentType::firstOrFail();

        // 1 وثيقة غير سرية لأكاديمي في الكلية أ
        Document::create([
            'employee_id' => $acadA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة أكاديمي أ عامة',
            'is_confidential' => false,
        ]);

        // 1 وثيقة سرية لأكاديمي في الكلية أ (يجب حجبها عن غير مدير النظام)
        Document::create([
            'employee_id' => $acadA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة أكاديمي أ سرية',
            'is_confidential' => true,
        ]);

        // 1 وثيقة لإداري في الكلية أ (يجب استبعادها لأن الفئة أكاديمي فقط)
        Document::create([
            'employee_id' => $admA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة إداري أ',
            'is_confidential' => false,
        ]);

        // 1 وثيقة لأكاديمي في الكلية ب (يجب استبعادها لأن النطاق الكلية أ)
        Document::create([
            'employee_id' => $acadB->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة أكاديمي ب',
            'is_confidential' => false,
        ]);

        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'archive.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('topCards', function (array $cards): bool {
            $labels = array_column($cards, 'label');
            $totalCard = collect($cards)->firstWhere('label', 'إجمالي الوثائق');

            return in_array('إجمالي الوثائق', $labels, true)
                && in_array('مرتبطة بقرار', $labels, true)
                && in_array('وثائق ملف شخصي', $labels, true)
                && ! in_array('الكادر فقط', $labels, true)
                && ($totalCard['value'] ?? null) === '1';
        });
        $response->assertDontSee('data-dashboard-scroll-root', false);
        $response->assertDontSee('role="tablist"', false);
        $response->assertSee('data-dashboard-density="detailed"', false);
        $response->assertSee('تغطية المستودع الرقمي واكتمال المرفقات');
        $response->assertSee('إجمالي الوثائق');
        $response->assertDontSee('الكادر فقط');
    }

    public function test_employees_only_user_scoped_to_faculty_and_academic_hides_administrative_and_other_faculties(): void
    {
        $org = $this->createOrgHierarchy();
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $this->createEmployeeInUnit($org['deptA2']->organizational_unit_id, [], 'academic');
        $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'employees.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('topCards', function (array $cards): bool {
            $labels = array_column($cards, 'label');
            $totalCard = collect($cards)->firstWhere('label', 'الكادر فقط');
            $acadCard = collect($cards)->firstWhere('label', 'اكاديمي');

            return ($totalCard['value'] ?? null) === '2'
                && ($acadCard['value'] ?? null) === '2'
                && ! in_array('اداري', $labels, true)
                && ! in_array('إجمالي الوثائق', $labels, true);
        });
    }

    public function test_decisions_only_user_sees_scoped_decisions_cards_and_matrices(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $acadB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $decType = DecisionType::firstOrFail();

        $decA = EmployeeDecision::create([
            'decision_number' => 'DEC-A-'.Str::random(5),
            'decision_year' => 2026,
            'annual_number' => (string) random_int(100, 999),
            'decision_type_id' => $decType->decision_type_id,
            'issue_date' => '2026-01-10',
            'is_valid' => true,
        ]);
        DB::table('employee_decision_members')->insert([
            'decision_id' => $decA->decision_id,
            'employee_id' => $acadA->employee_id,
        ]);

        $decB = EmployeeDecision::create([
            'decision_number' => 'DEC-B-'.Str::random(5),
            'decision_year' => 2026,
            'annual_number' => (string) random_int(100, 999),
            'decision_type_id' => $decType->decision_type_id,
            'issue_date' => '2026-01-11',
            'is_valid' => false,
        ]);
        DB::table('employee_decision_members')->insert([
            'decision_id' => $decB->decision_id,
            'employee_id' => $acadB->employee_id,
        ]);

        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'decisions.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic',
            $acadA->employee_id
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('topCards', function (array $cards): bool {
            $totalCard = collect($cards)->firstWhere('label', 'إجمالي القرارات');
            $validCard = collect($cards)->firstWhere('label', 'قرارات سارية');
            $expiredCard = collect($cards)->firstWhere('label', 'قرارات منتهية');

            return ($totalCard['value'] ?? null) === '1'
                && ($validCard['value'] ?? null) === '1'
                && ($expiredCard['value'] ?? null) === '0';
        });
    }

    public function test_two_screens_user_gets_balanced_cards_and_switchable_panels(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $docType = DocumentType::firstOrFail();

        Document::create([
            'employee_id' => $acadA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة شاشة مزدوجة',
            'is_confidential' => false,
        ]);

        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'employees.view', 'archive.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('topCards', function (array $cards): bool {
            $labels = array_column($cards, 'label');

            return count($cards) === 4
                && in_array('الكادر فقط', $labels, true)
                && in_array('الكادر النشط بالخدمة', $labels, true)
                && in_array('إجمالي الوثائق', $labels, true)
                && in_array('مرتبطة بقرار', $labels, true);
        });
        $response->assertSee('data-dashboard-balanced-root', false);
        $response->assertSee('data-dashboard-density="balanced"', false);
        $response->assertDontSee('role="tablist"', false);
        $response->assertSee('data-dashboard-panel="employees"', false);
        $response->assertSee('data-dashboard-panel="archive"', false);
        $response->assertSee('employees-chart-gender', false);
        $response->assertSee('employees-chart-third', false);
        $response->assertSee('archive-chart-gender', false);
        $response->assertSee('archive-chart-third', false);
        $response->assertDontSee('data-dashboard-panel="change_requests"', false);
        $response->assertDontSee('data-dashboard-panel="decisions"', false);
    }

    public function test_multi_screen_user_sees_all_permitted_modules_including_change_requests_and_roles_scoped(): void
    {
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $admA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'administrative');
        $acadB = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $requester = $this->createCustomRoleUser(
            ['dashboard.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['all'],
            'all'
        );

        // طلب اعتماد لأكاديمي في الكلية أ (يجب أن يظهر)
        ChangeRequest::create([
            'employee_id' => $acadA->employee_id,
            'requested_by_user_id' => $requester->user_id,
            'request_type' => 'data_update',
            'change_category' => 'personal',
            'requested_values' => ['phone_number' => '777000111'],
            'status' => 'pending',
        ]);

        // طلب اعتماد لإداري في الكلية أ (يجب استبعاده)
        ChangeRequest::create([
            'employee_id' => $admA->employee_id,
            'requested_by_user_id' => $requester->user_id,
            'request_type' => 'data_update',
            'change_category' => 'personal',
            'requested_values' => ['phone_number' => '777000222'],
            'status' => 'pending',
        ]);

        // طلب اعتماد لأكاديمي في الكلية ب (يجب استبعاده)
        ChangeRequest::create([
            'employee_id' => $acadB->employee_id,
            'requested_by_user_id' => $requester->user_id,
            'request_type' => 'data_update',
            'change_category' => 'personal',
            'requested_values' => ['phone_number' => '777000333'],
            'status' => 'pending',
        ]);

        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'employees.view', 'archive.view', 'decisions.view', 'change_requests.view', 'roles.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertViewHas('topCards', function (array $cards): bool {
            $labels = array_column($cards, 'label');
            $empCard = collect($cards)->firstWhere('label', 'الكادر فقط');
            $crCard = collect($cards)->firstWhere('label', 'الاعتمادات المعلقة');

            return count($cards) === 5
                && in_array('الكادر فقط', $labels, true)
                && in_array('إجمالي الوثائق', $labels, true)
                && in_array('إجمالي القرارات', $labels, true)
                && in_array('الاعتمادات المعلقة', $labels, true)
                && in_array('الأدوار الوظيفية', $labels, true)
                && ($empCard['value'] ?? null) === '1'
                && ($crCard['value'] ?? null) === '1';
        });

        $response->assertSee('--summary-card-count: 5;', false);
        $response->assertSee('dashboard-summary-compact', false);
        $response->assertSee('data-dashboard-executive-root', false);
        $response->assertSee('data-dashboard-density="executive"', false);
        $response->assertDontSee('data-dashboard-scroll-root', false);
        $response->assertDontSee('role="tablist"', false);
        $response->assertSee('data-dashboard-panel="employees"', false);
        $response->assertSee('data-dashboard-panel="archive"', false);
        $response->assertSee('data-dashboard-panel="decisions"', false);
        $response->assertSee('data-dashboard-panel="change_requests"', false);
        $response->assertSee('data-dashboard-panel="users_roles"', false);
        $response->assertSee('data-staff-distribution-bars', false);
        $response->assertSee('data-staff-category="academic"', false);
        $response->assertDontSee('data-staff-category="administrative"', false);
        $response->assertSee('نسبة النشاط');
        $response->assertSee('exec-archive-chart', false);
        $response->assertSee('data-archive-staff-list', false);
        $response->assertSee('data-archive-document-types', false);
        $response->assertSee('exec-decisions-chart', false);
        $response->assertSee('data-legal-status-list', false);
        $response->assertSee('exec-change_requests-chart', false);
        $response->assertSee('data-change-request-status-list', false);
        $response->assertSee('data-user-role-mini-bars', false);
        $response->assertDontSee('exec-users_roles-chart', false);
        $response->assertSee('>الكادر</h3>', false);
        $response->assertSee('>الأرشيف</h3>', false);
        $response->assertDontSee('شاشة الكادر');
        $response->assertDontSee('شاشة الأرشيف');
        $response->assertDontSee('تغطية المستودع الرقمي واكتمال المرفقات');
        $response->assertDontSee('data-dashboard-panel="audit_logs"', false);
        $response->assertDontSee('border-r border-slate-200 pr-3', false);

        // التحقق من عدم وجود أعمدة فارغة عند 3 مصفوفات أو 4 مصفوفات أو 5 مصفوفات
        $response->assertViewHas('modulePanels', function (array $panels): bool {
            $usersRoles = collect($panels)->firstWhere('key', 'users_roles');
            $employees = collect($panels)->firstWhere('key', 'employees');

            return count($usersRoles['blocks'] ?? []) === 3
                && count($employees['blocks'] ?? []) === 3;
        });
    }

    public function test_dashboard_cache_is_strictly_isolated_across_scopes_and_confidentiality(): void
    {
        Cache::flush();
        $org = $this->createOrgHierarchy();
        $acadA = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $acadB1 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');
        $acadB2 = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [], 'academic');

        $docType = DocumentType::firstOrFail();
        Document::create([
            'employee_id' => $acadA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة عامة أ',
            'is_confidential' => false,
        ]);
        Document::create([
            'employee_id' => $acadA->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة سرية أ',
            'is_confidential' => true,
        ]);

        $userFacultyA = $this->createCustomRoleUser(
            ['dashboard.view', 'employees.view', 'archive.view'],
            'faculty',
            $org['facultyA']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $userFacultyB = $this->createCustomRoleUser(
            ['dashboard.view', 'employees.view', 'archive.view'],
            'faculty',
            $org['facultyB']->organizational_unit_id,
            ['academic'],
            'academic'
        );

        $this->actingAsAppUser($userFacultyA);
        $respA = $this->get(route('dashboard'));
        $respA->assertOk();
        $respA->assertViewHas('topCards', function (array $cards): bool {
            $emp = collect($cards)->firstWhere('label', 'الكادر فقط');
            $doc = collect($cards)->firstWhere('label', 'إجمالي الوثائق');

            return ($emp['value'] ?? null) === '1' && ($doc['value'] ?? null) === '1';
        });

        $this->actingAsAppUser($userFacultyB);
        $respB = $this->get(route('dashboard'));
        $respB->assertOk();
        $respB->assertViewHas('topCards', function (array $cards): bool {
            $emp = collect($cards)->firstWhere('label', 'الكادر فقط');
            $doc = collect($cards)->firstWhere('label', 'إجمالي الوثائق');

            return ($emp['value'] ?? null) === '2' && ($doc['value'] ?? null) === '0';
        });
    }

    public function test_roles_only_user_gets_detailed_governance_statistics_not_empty_cards(): void
    {
        $user = $this->createCustomRoleUser(
            ['dashboard.view', 'roles.view'],
            'university',
            null,
            ['all'],
            'all'
        );

        $this->actingAsAppUser($user);
        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('data-dashboard-density="detailed"', false);
        $response->assertSee('توزيع المستخدمين حسب الأدوار');
        $response->assertSee('عدد الصلاحيات الممنوحة لكل دور');
        $response->assertSee('توزيع الأدوار حسب النطاق الافتراضي');
    }
}
