<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Document;
use App\Models\DocumentType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrthogonalPermissionScopeMatrixTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_view_only_on_self_scope_opens_dashboard_with_empty_state(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف الرئيسية فقط',
        ]);
        $dashOnlyRole = AppRole::create([
            'role_code' => 'DASH_ONLY_'.Str::upper(Str::random(5)),
            'role_name' => 'رئيسية فقط '.Str::random(4),
            'default_scope_level' => 'self',
            'data_domain' => 'self',
            'is_active' => true,
        ]);
        $dashOnlyRole->permissions()->sync(
            AppPermission::whereIn('permission_code', ['dashboard.view', 'profile.view'])->pluck('permission_id')->all()
        );
        $user = AppUser::create([
            'username' => 'dash_only_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => 'self',
            'data_domain' => 'self',
            'employee_id' => $emp->employee_id,
            'is_active' => true,
        ]);
        $user->roles()->sync([$dashOnlyRole->role_id]);

        $this->actingAsAppUser($user);

        $response = $this->get(route('dashboard'))->assertOk();
        $response->assertSee('data-nav-tab="dashboard"', false);
        $response->assertSee('data-nav-tab="profile"', false);
        $response->assertSee('لا توجد بيانات أو إحصائيات متاحة');
        $response->assertDontSee('data-nav-tab="employees"', false);
        $response->assertDontSee('data-nav-tab="archive"', false);
    }

    public function test_dashboard_and_employees_view_on_self_scope_shows_only_own_record_and_stats(): void
    {
        $org = $this->createOrgHierarchy();
        $ownEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'أحمد النطاق الشخصي الوحيد',
        ], 'academic');
        $otherEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'زميل مخفي خارج النطاق',
        ], 'academic');

        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $ownEmp, 'self', [
            'dashboard.view',
            'employees.view',
        ]);

        $this->assertTrue($user->canAccessEmployeesDirectory());
        $this->actingAsAppUser($user);

        // الرئيسية تفتح وتعرض مؤشر موظف واحد فقط (ملفه الشخصي)
        $dashboard = $this->get(route('dashboard'))->assertOk();
        $dashboard->assertSee('data-nav-tab="dashboard"', false);
        $dashboard->assertSee('data-nav-tab="employees"', false);
        $dashboard->assertSee('data-nav-tab="profile"', false);
        $dashboard->assertDontSee('لا توجد بيانات أو إحصائيات متاحة');
        $this->assertSame(1, (int) $dashboard->viewData('staffCounts')['total']);
        $this->assertSame(1, (int) $dashboard->viewData('staffCounts')['academic']);

        // شاشة الكادر تفتح وتعرض سجله الشخصي فقط بدون أي زميل آخر
        $employees = $this->get(route('employees.index'))->assertOk();
        $employees->assertSee($ownEmp->full_name_ar);
        $employees->assertDontSee($otherEmp->full_name_ar);
    }

    public function test_employees_view_on_self_scope_without_linked_employee_shows_empty_list(): void
    {
        $org = $this->createOrgHierarchy();
        $otherEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف لا يجب رؤيته لغير المرتبط',
        ]);

        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, null, 'self', [
            'employees.view',
        ]);

        $this->actingAsAppUser($user);

        $response = $this->get(route('employees.index'))->assertOk();
        $response->assertSee('data-nav-tab="employees"', false);
        $response->assertDontSee($otherEmp->full_name_ar);
    }

    public function test_archive_view_on_self_scope_opens_archive_showing_only_own_documents(): void
    {
        $org = $this->createOrgHierarchy();
        $ownEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $otherEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $docTypeId = DocumentType::query()->value('document_type_id');

        $ownDoc = Document::create([
            'employee_id' => $ownEmp->employee_id,
            'document_type_id' => $docTypeId,
            'document_title' => 'وثيقة النطاق الشخصي المسموحة',
            'document_date' => now()->toDateString(),
            'is_active' => true,
        ]);
        $otherDoc = Document::create([
            'employee_id' => $otherEmp->employee_id,
            'document_type_id' => $docTypeId,
            'document_title' => 'وثيقة زميل محجوبة تماماً',
            'document_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $ownEmp, 'self', [
            'archive.view',
        ]);

        $this->assertTrue($user->canAccessArchiveDirectory());
        $this->actingAsAppUser($user);

        $archive = $this->get(route('archive.index'))->assertOk();
        $archive->assertSee('data-nav-tab="archive"', false);
        $archive->assertSee($ownDoc->document_title);
        $archive->assertDontSee($otherDoc->document_title);

        $this->getJson(route('archive.employee_documents', $ownEmp->employee_id))
            ->assertOk()
            ->assertJsonCount(1, 'documents')
            ->assertJsonPath('documents.0.document_title', $ownDoc->document_title);
    }

    public function test_updating_employee_self_user_preserves_explicit_dashboard_view_permission(): void
    {
        $this->actingAsSuperAdmin();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();
        $dashPerm = AppPermission::where('permission_code', 'dashboard.view')->firstOrFail();

        $user = AppUser::create([
            'username' => 'keep_dash_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'self',
            'data_domain' => 'self',
        ]);
        $user->roles()->sync([$selfRole->role_id]);

        $this->put(route('users.update', $user->user_id), [
            'username' => $user->username,
            'role_ids' => [$selfRole->role_id],
            'scope_level' => 'self',
            'data_domain' => 'self',
            'direct_permission_ids' => [$dashPerm->permission_id],
            'sync_direct_permissions' => '1',
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasPermission('dashboard.view'));
    }

    public function test_employees_update_on_self_scope_allows_editing_own_record_only(): void
    {
        $org = $this->createOrgHierarchy();
        $ownEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف مخوّل بتعديل ملفه',
        ]);
        $otherEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'موظف آخر يمنع تعديله',
        ]);

        $user = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $ownEmp, 'self', [
            'employees.view',
            'employees.update',
        ]);

        $this->actingAsAppUser($user);
        $this->get(route('employees.edit', $ownEmp->employee_id))->assertOk();
        $this->get(route('employees.edit', $otherEmp->employee_id))->assertForbidden();
    }

    public function test_permissions_matrix_displays_orthogonal_note_and_locks_owner_only_delete_checkboxes_for_non_super_roles(): void
    {
        $this->actingAsSuperAdmin();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        $html = $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'roles',
            'role_id' => $selfRole->role_id,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString('الصلاحية تحدّد الشاشات والعمليات المتاحة للمستخدم', $html);
        $this->assertMatchesRegularExpression('/data-perm-code="employees\.delete"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/data-perm-code="archive\.delete"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/data-perm-code="decisions\.delete"[^>]*disabled/', $html);
    }
}
