<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use Database\Seeders\SystemAuthSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RolePermissionsMatrixTest extends TestCase
{
    use DatabaseTransactions;

    public function test_users_and_matrix_tabs_render_only_the_active_panel(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $usersHtml = $this->get(route('users.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="panel-users"', $usersHtml);
        $this->assertStringNotContainsString('id="panel-matrix"', $usersHtml);

        $matrixHtml = $this->get(route('users.index', ['tab' => 'matrix']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="panel-matrix"', $matrixHtml);
        $this->assertStringNotContainsString('id="panel-users"', $matrixHtml);
        $panelPosition = strpos($matrixHtml, 'id="panel-matrix"');
        $modeSwitchPosition = strpos($matrixHtml, 'aria-label="نوع مصفوفة الصلاحيات"');
        $this->assertNotFalse($panelPosition);
        $this->assertNotFalse($modeSwitchPosition);
        $this->assertGreaterThan($panelPosition, $modeSwitchPosition);
        $this->assertStringNotContainsString('id="matrix-user-search-box"', $matrixHtml);

        $matrixUsersHtml = $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $admin->user_id]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('id="matrix-user-search-box"', $matrixUsersHtml);
        $this->assertStringContainsString('id="toolbar-matrix-controls" class="order-first', $matrixUsersHtml);
        $searchPosition = strpos($matrixUsersHtml, 'id="matrix-user-search-box"');
        $matrixPanelPosition = strpos($matrixUsersHtml, 'id="panel-matrix"');
        $this->assertNotFalse($searchPosition);
        $this->assertNotFalse($matrixPanelPosition);
        $this->assertLessThan($matrixPanelPosition, $searchPosition);
    }

    public function test_users_matrix_tab_renders_roles_and_users_modes(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();

        $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'roles',
            'role_id' => $superRole->role_id,
        ]))
            ->assertOk()
            ->assertSee('مصفوفة الصلاحيات')
            ->assertSee('إضافة دور')
            ->assertSee('الرئيسية')
            ->assertSee('الكادر')
            ->assertSee('الصلاحيات')
            ->assertDontSee('شاشة الكادر')
            ->assertSee('roles.delete')
            ->assertSee('تحديد الكل')
            ->assertSee('employees.view');

        $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $admin->user_id]))
            ->assertOk()
            ->assertSee('صلاحيات المستخدمين')
            ->assertSee($admin->username);
    }

    public function test_admin_can_create_update_assign_permissions_and_delete_role(): void
    {
        $this->actingAsSuperAdmin();

        $viewReports = AppPermission::where('permission_code', 'reports.view')->firstOrFail();
        $viewArchive = AppPermission::where('permission_code', 'archive.view')->firstOrFail();
        $manageArchive = AppPermission::where('permission_code', 'archive.create')->firstOrFail();

        // 1. Create role
        $createRes = $this->post(route('users.roles.store'), [
            'role_name' => 'مدقق التقارير التجريبي',
            'role_code' => 'test_report_auditor',
            'description' => 'دور تجريبي لمصفوفة الصلاحيات',
        ]);
        $createRes->assertRedirect();

        $role = AppRole::where('role_code', 'TEST_REPORT_AUDITOR')->firstOrFail();
        $this->assertSame('مدقق التقارير التجريبي', $role->role_name);

        // 2a. Non-view permission without view on same screen is blocked
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $role->role_id,
            'permissions' => [$viewReports->permission_id, $manageArchive->permission_id],
        ])->assertRedirect();
        $this->assertSame(['reports.view'], $role->fresh()->permissions()->pluck('permission_code')->all());

        // 2b. Update role permissions via matrix with view prerequisite satisfied
        $permRes = $this->post(route('users.role_permissions.update'), [
            'role_id' => $role->role_id,
            'permissions' => [$viewReports->permission_id, $viewArchive->permission_id, $manageArchive->permission_id],
        ]);
        $permRes->assertRedirect(route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id]));
        $this->assertCount(3, $role->fresh()->permissions);

        // 3. Update role metadata
        $updateRes = $this->put(route('users.roles.update', $role->role_id), [
            'role_name' => 'مدقق التقارير المحدث',
            'role_code' => 'TEST_REPORT_AUDITOR_V2',
            'description' => 'وصف محدث',
        ]);
        $updateRes->assertRedirect();
        $role->refresh();
        $this->assertSame('مدقق التقارير المحدث', $role->role_name);
        $this->assertSame('TEST_REPORT_AUDITOR_V2', $role->role_code);

        // 4. Cannot delete role if assigned to a user
        $user = AppUser::create([
            'username' => 'matrix_temp_user_'.uniqid(),
            'password_hash' => Hash::make('Pass12345'),
            'scope_level' => 'university',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $user->roles()->attach($role->role_id);

        $blockedDelete = $this->delete(route('users.roles.destroy', $role->role_id));
        $blockedDelete->assertRedirect();
        $this->assertDatabaseHas('app_roles', ['role_id' => $role->role_id]);

        // 5. Detach user and delete role successfully
        $user->roles()->detach($role->role_id);
        $deleteRes = $this->delete(route('users.roles.destroy', $role->role_id));
        $deleteRes->assertRedirect(route('users.index', ['tab' => 'matrix', 'mode' => 'roles']));
        $this->assertDatabaseMissing('app_roles', ['role_id' => $role->role_id]);
    }

    public function test_super_admin_role_cannot_be_deleted_or_renamed_code(): void
    {
        $this->actingAsSuperAdmin();

        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();

        $this->delete(route('users.roles.destroy', $superRole->role_id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('app_roles', ['role_id' => $superRole->role_id]);
    }

    public function test_roles_matrix_is_super_admin_only_and_roles_permissions_cannot_be_removed_from_super_admin(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $rolesPermissionIds = AppPermission::where('screen_key', 'roles')
            ->orWhere('permission_code', 'like', 'roles.%')
            ->pluck('permission_id')
            ->all();

        $this->assertNotEmpty($rolesPermissionIds);

        $matrixHtml = $this->get(route('users.index', [
            'tab' => 'matrix',
            'mode' => 'roles',
            'role_id' => $superRole->role_id,
        ]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-perm-code="roles\.view"[^>]*disabled/', $matrixHtml);

        $this->post(route('users.role_permissions.update'), [
            'role_id' => $superRole->role_id,
            'permissions' => [],
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(
            $rolesPermissionIds,
            $superRole->fresh()->permissions()
                ->whereIn('app_permissions.permission_id', $rolesPermissionIds)
                ->pluck('app_permissions.permission_id')
                ->all()
        );

        $nonAdmin = $this->createScopedUser(
            'university',
            'UNIVERSITY_LEADERSHIP',
            null,
            null,
            'all',
            ['users.view', 'roles.view', 'roles.update']
        );
        $this->actingAsAppUser($nonAdmin);
        $this->get(route('users.index'))->assertOk()->assertDontSee('id="tab-btn-matrix"', false);
        $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'roles']))->assertForbidden();
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $superRole->role_id,
            'permissions' => [],
        ])->assertForbidden();

        $this->actingAsSuperAdmin();
        $customRole = AppRole::create([
            'role_name' => 'دور اختبار شاشة الصلاحيات',
            'role_code' => 'TEST_ROLES_SCREEN',
            'description' => 'اختبار عدم منح صلاحيات شاشة الصلاحيات لدور آخر',
        ]);
        $this->post(route('users.role_permissions.update'), [
            'role_id' => $customRole->role_id,
            'permissions' => $rolesPermissionIds,
        ])->assertRedirect();

        $this->assertDatabaseMissing('role_permissions', [
            'role_id' => $customRole->role_id,
        ]);
    }

    public function test_user_direct_permissions_redirect_back_to_matrix_when_requested(): void
    {
        $this->actingAsSuperAdmin();

        $user = AppUser::create([
            'username' => 'matrix_direct_user_'.uniqid(),
            'password_hash' => Hash::make('Pass12345'),
            'scope_level' => 'university',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $perm = AppPermission::where('permission_code', 'reports.view')->firstOrFail();

        $res = $this->post(route('users.direct_permissions.update', $user->user_id), [
            'redirect_tab' => 'matrix',
            'permissions' => [$perm->permission_id],
        ]);

        $res->assertRedirect(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $user->user_id]));
        $this->assertTrue($user->fresh()->directPermissions->contains('permission_id', $perm->permission_id));

        $matrixHtml = $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $user->user_id]))
            ->assertStatus(200)
            ->getContent();
        $this->assertStringContainsString('matrix-user-search-input', $matrixHtml);
        $this->assertStringContainsString('value=""', $matrixHtml);
        $this->assertStringNotContainsString($user->username.' — ', $matrixHtml);

        $searchRes = $this->getJson(route('users.matrix_search', ['q' => $user->username]))
            ->assertStatus(200)
            ->assertJsonFragment(['user_id' => $user->user_id])
            ->assertJsonStructure([['user_id', 'name', 'meta', 'label', 'url']]);
        $this->assertLessThanOrEqual(15, count($searchRes->json()));

        // Direct create permission without view (direct or inherited) is blocked
        $archiveCreate = AppPermission::where('permission_code', 'archive.create')->firstOrFail();
        $archiveView = AppPermission::where('permission_code', 'archive.view')->firstOrFail();

        $this->post(route('users.direct_permissions.update', $user->user_id), [
            'redirect_tab' => 'matrix',
            'permissions' => [$archiveCreate->permission_id],
        ])->assertRedirect();
        $this->assertFalse($user->fresh()->directPermissions->contains('permission_id', $archiveCreate->permission_id));

        // Once view is inherited via role, direct create permission is accepted
        $viewerRole = AppRole::create([
            'role_code' => 'ARCHIVE_VIEWER_'.uniqid(),
            'role_name' => 'مستعرض أرشيف تجريبي',
        ]);
        $viewerRole->permissions()->sync([$archiveView->permission_id]);
        $user->roles()->sync([$viewerRole->role_id]);

        $this->post(route('users.direct_permissions.update', $user->user_id), [
            'redirect_tab' => 'matrix',
            'permissions' => [$archiveCreate->permission_id],
        ])->assertRedirect();
        $this->assertTrue($user->fresh()->directPermissions->contains('permission_id', $archiveCreate->permission_id));
    }

    public function test_granular_view_vs_create_enforcement_across_web_and_api(): void
    {
        $this->actingAsSuperAdmin();

        $role = AppRole::create([
            'role_code' => 'VIEW_ONLY_DECISIONS_'.uniqid(),
            'role_name' => 'مطلع على القرارات فقط',
            'description' => 'يملك عرض القرارات فقط دون إضافة أو تعديل أو حذف',
        ]);
        $viewDecisions = AppPermission::where('permission_code', 'decisions.view')->firstOrFail();
        $role->permissions()->sync([$viewDecisions->permission_id]);

        $user = AppUser::create([
            'username' => 'view_only_dec_'.uniqid(),
            'password_hash' => Hash::make('Pass12345'),
            'scope_level' => 'university',
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->role_id]);

        // Web: مسموح بالعرض وممنوع من الإضافة والحذف
        $this->actingAsAppUser($user);
        $this->get(route('decisions.index'))->assertOk();
        $this->postJson(route('decisions.store'), [])->assertStatus(403);
        $this->deleteJson(route('decisions.destroy', Str::uuid()->toString()))->assertStatus(403);
    }

    public function test_role_with_zero_permissions_grants_no_default_permissions(): void
    {
        $this->seed(SystemAuthSeeder::class);

        $role = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $role->permissions()->sync([]);

        $user = AppUser::create([
            'username' => 'empty_role_'.Str::lower(Str::random(5)),
            'password_hash' => Hash::make('Pass12345'),
            'is_active' => true,
            'scope_level' => 'faculty',
            'data_domain' => 'all',
            'allowed_staff_types' => ['all'],
        ]);
        $user->roles()->sync([$role->role_id]);

        $fresh = $user->fresh(['roles.permissions', 'directPermissions']);
        $this->assertSame([], $fresh->effectivePermissions());
        $this->assertFalse($fresh->hasPermission('employees.view'));
        $this->assertFalse($fresh->hasPermission('reports.view'));
        $this->assertFalse($fresh->hasPermission('decisions.view'));

        $this->actingAsAppUser($fresh);
        $this->getJson(route('employees.index'))->assertStatus(403);
        $this->getJson(route('reports.index'))->assertStatus(403);
        $this->getJson(route('decisions.index'))->assertStatus(403);
    }
}
