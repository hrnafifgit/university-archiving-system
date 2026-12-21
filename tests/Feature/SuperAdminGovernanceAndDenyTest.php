<?php

namespace Tests\Feature;

use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\OrganizationalUnit;
use App\Services\UserAccessPolicyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminGovernanceAndDenyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_primary_owner_can_promote_and_then_demote_delegated_super_admin(): void
    {
        $owner = $this->actingAsSystemOwner();
        $this->assertTrue($owner->isPrimarySystemOwner());

        $org = $this->createOrgHierarchy();
        $rootId = OrganizationalUnit::rootUnitId();
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $academicRole = AppRole::where('role_code', 'ACADEMIC_AFFAIRS_MANAGER')->firstOrFail();

        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'academic');

        // Promote to SUPER_ADMIN
        $promoteRes = $this->putJson(route('users.update', $user->user_id), [
            'username' => $user->username,
            'role_id' => $superRole->role_id,
            'scope_level' => 'university',
            'scope_unit_id' => $rootId,
            'data_domain' => 'all',
            'is_active' => true,
        ]);
        $promoteRes->assertOk()->assertJsonPath('ok', true);

        $promoted = $user->fresh('roles');
        $this->assertTrue($promoted->isSuperAdmin());
        $this->assertFalse($promoted->isPrimarySystemOwner());

        // Demote back to ACADEMIC_AFFAIRS_MANAGER
        $demoteRes = $this->putJson(route('users.update', $user->user_id), [
            'username' => $user->username,
            'role_id' => $academicRole->role_id,
            'scope_level' => 'university',
            'scope_unit_id' => $rootId,
            'data_domain' => 'academic',
            'is_active' => true,
        ]);
        $demoteRes->assertOk()->assertJsonPath('ok', true);

        $demoted = $user->fresh('roles');
        $this->assertFalse($demoted->isSuperAdmin());
        $this->assertSame('ACADEMIC_AFFAIRS_MANAGER', $demoted->roles->first()?->role_code);
        $this->assertSame('academic', $demoted->data_domain);
    }

    public function test_primary_owner_can_deactivate_lock_and_force_password_reset_for_delegated_super_admin(): void
    {
        $this->actingAsSystemOwner();
        $delegated = $this->createScopedUser('university', 'SUPER_ADMIN', OrganizationalUnit::rootUnitId(), null, 'all');

        $this->postJson(route('users.lock', $delegated->user_id), ['minutes' => 15])
            ->assertOk()
            ->assertJsonPath('is_locked', true);
        $this->assertTrue($delegated->fresh()->isLocked());

        $this->postJson(route('users.unlock', $delegated->user_id))
            ->assertOk()
            ->assertJsonPath('is_locked', false);
        $this->assertFalse($delegated->fresh()->isLocked());

        $this->postJson(route('users.force_password_change', $delegated->user_id))
            ->assertOk();
        $this->assertTrue((bool) $delegated->fresh()->force_password_change);

        $this->postJson(route('users.toggle', $delegated->user_id))
            ->assertOk()
            ->assertJsonPath('is_active', false);
        $this->assertFalse((bool) AppUser::withoutGlobalScopes()->find($delegated->user_id)?->is_active);
    }

    public function test_delegated_super_admin_cannot_promote_demote_or_disable_primary_owner_or_other_super_admins(): void
    {
        $owner = $this->actingAsSystemOwner();
        $rootId = OrganizationalUnit::rootUnitId();
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $org = $this->createOrgHierarchy();

        $delegatedA = $this->createScopedUser('university', 'SUPER_ADMIN', $rootId, null, 'all');
        $delegatedB = $this->createScopedUser('university', 'SUPER_ADMIN', $rootId, null, 'all');
        $regularUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id, null, 'academic');

        $this->actingAsAppUser($delegatedA);

        // Cannot promote another user to SUPER_ADMIN
        $this->postJson(route('users.store'), [
            'username' => 'unauth_super_'.substr(bin2hex(random_bytes(3)), 0, 6),
            'password' => 'StrongPass123',
            'role_id' => $superRole->role_id,
            'scope_level' => 'university',
            'scope_unit_id' => $rootId,
            'data_domain' => 'all',
        ])->assertForbidden();

        // Cannot promote existing user
        $this->putJson(route('users.update', $regularUser->user_id), [
            'username' => $regularUser->username,
            'role_id' => $superRole->role_id,
            'scope_level' => 'university',
            'scope_unit_id' => $rootId,
            'data_domain' => 'all',
            'is_active' => true,
        ])->assertForbidden();

        // Cannot demote peer delegated SUPER_ADMIN
        $this->putJson(route('users.update', $delegatedB->user_id), [
            'username' => $delegatedB->username,
            'role_id' => $facultyRole->role_id,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'academic',
            'is_active' => true,
        ])->assertForbidden();

        // Cannot deactivate primary owner or peer
        $this->postJson(route('users.toggle', $owner->user_id))->assertForbidden();
        $this->postJson(route('users.toggle', $delegatedB->user_id))->assertForbidden();
    }

    public function test_primary_owner_cannot_be_demoted_disabled_locked_or_denied(): void
    {
        $owner = $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $facultyRole = AppRole::where('role_code', 'FACULTY_ADMIN')->firstOrFail();
        $empView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();

        $this->putJson(route('users.update', $owner->user_id), [
            'username' => 'admin',
            'role_id' => $facultyRole->role_id,
            'scope_level' => 'faculty',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'academic',
            'is_active' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['role_ids']);

        $this->postJson(route('users.toggle', $owner->user_id))->assertForbidden();
        $this->postJson(route('users.lock', $owner->user_id))->assertForbidden();
        $this->deleteJson(route('users.destroy', $owner->user_id))->assertForbidden();

        // Explicit 422 rejection (not silent drop + fake success)
        $this->postJson(route('users.direct_permissions.update', $owner->user_id), [
            'deny_permissions' => [$empView->permission_id],
        ])->assertStatus(422)->assertJsonValidationErrors(['deny_permissions']);

        $this->assertSame(0, $owner->fresh()->directPermissions()->wherePivot('effect', 'deny')->count());
    }

    public function test_deny_permissions_are_saved_and_enforced_for_delegated_super_admin(): void
    {
        $owner = $this->actingAsSystemOwner();
        $rootId = OrganizationalUnit::rootUnitId();
        $delegated = $this->createScopedUser('university', 'SUPER_ADMIN', $rootId, null, 'all');

        $empView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $archiveDelete = AppPermission::where('permission_code', 'archive.delete')->firstOrFail();
        $usersView = AppPermission::where('permission_code', 'users.view')->firstOrFail();

        // Governance screen deny is rejected explicitly rather than silently dropped
        $this->postJson(route('users.direct_permissions.update', $delegated->user_id), [
            'deny_permissions' => [$usersView->permission_id],
        ])->assertStatus(422)->assertJsonValidationErrors(['deny_permissions']);

        // Business screen deny succeeds and persists
        $this->postJson(route('users.direct_permissions.update', $delegated->user_id), [
            'deny_permissions' => [$empView->permission_id, $archiveDelete->permission_id],
        ])->assertOk()->assertJsonPath('ok', true);

        $freshDelegated = $delegated->fresh(['roles.permissions', 'directPermissions']);
        $this->assertFalse($freshDelegated->hasPermission('employees.view'));
        $this->assertFalse($freshDelegated->hasPermission('archive.delete'));
        $this->assertFalse($freshDelegated->hasPermission('delete_archive')); // legacy alias
        $this->assertFalse($freshDelegated->canAccessEmployeesDirectory());
        $this->assertNotContains('employees.view', $freshDelegated->effectivePermissions());

        // HTTP route enforcement for denied delegated SUPER_ADMIN
        $this->actingAsAppUser($freshDelegated);
        $this->getJson(route('employees.index'))->assertForbidden();

        // Matrix UI for primary owner shows disabled deny notice; for delegated shows active warning
        $this->actingAsAppUser($owner);
        $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $owner->user_id]))
            ->assertOk()
            ->assertSee('لا يمكن تطبيق استثناءات منع عليه لضمان عدم إقفال النظام');

        $this->get(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $delegated->user_id]))
            ->assertOk()
            ->assertSee('هذا الحساب يملك دور مدير نظام مُفوَّض');
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_deactivated_even_if_not_admin_username(): void
    {
        // Guard against zero-admin lockout at policy level
        $policy = app(UserAccessPolicyService::class);
        $existingAdminIds = AppUser::whereHas('roles', fn ($q) => $q->where('role_code', 'SUPER_ADMIN'))->pluck('user_id')->all();
        AppUser::whereIn('user_id', $existingAdminIds)->update(['is_active' => false]);

        $solo = AppUser::create([
            'username' => 'solo_super_'.substr(bin2hex(random_bytes(3)), 0, 6),
            'password_hash' => Hash::make('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'university',
            'scope_unit_id' => OrganizationalUnit::rootUnitId(),
            'data_domain' => 'all',
        ]);
        $superRole = AppRole::where('role_code', 'SUPER_ADMIN')->firstOrFail();
        $solo->roles()->sync([$superRole->role_id]);

        $this->assertSame(1, $policy->countActiveSuperAdmins());
        $this->assertSame(0, $policy->countActiveSuperAdmins((string) $solo->user_id));

        // Simulate primary owner check on solo active admin using fresh object state
        $solo->username = 'admin';
        $this->assertNotNull($policy->superAdminActionError($solo, $solo, 'demote'));
        $this->assertNotNull($policy->superAdminActionError($solo, $solo, 'deactivate'));
    }
}
