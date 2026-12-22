<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserUnitScopeOverrideTest extends TestCase
{
    use DatabaseTransactions;

    public function test_individual_user_with_self_role_keeps_unit_scope_even_if_hidden_scope_level_is_stale_self(): void
    {
        $this->actingAsSuperAdmin();

        $org = $this->createOrgHierarchy();
        $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->firstOrFail();

        $user = AppUser::create([
            'username' => 'scoped_self_'.Str::lower(Str::random(6)),
            'password_hash' => bcrypt('StrongPass123'),
            'is_active' => true,
            'scope_level' => 'self',
            'scope_unit_id' => null,
            'data_domain' => 'self',
        ]);
        $user->roles()->sync([$selfRole->role_id]);

        // Simulate stale hidden scope_level='self' while visible scope_mode_ui='unit' and a faculty unit is selected
        $this->put(route('users.update', $user->user_id), [
            'username' => $user->username,
            'role_id' => $selfRole->role_id,
            'role_driven' => '0',
            'scope_mode_ui' => 'unit',
            'scope_level' => 'self',
            'scope_unit_id' => $org['facultyA']->organizational_unit_id,
            'data_domain' => 'all',
            'is_active' => '1',
        ])->assertRedirect();

        $fresh = $user->fresh();
        $this->assertSame($org['facultyA']->effectiveScopeLevel(), $fresh->scope_level);
        $this->assertSame($org['facultyA']->organizational_unit_id, $fresh->scope_unit_id);
        $this->assertSame('all', $fresh->data_domain);
        $this->assertFalse($fresh->isSelfOnly());

        $expectedIds = OrganizationalUnit::selfAndDescendantIds($org['facultyA']->organizational_unit_id);
        $this->assertEqualsCanonicalizing($expectedIds, $fresh->accessibleUnitIds());

        // Also ensure unit mode without selecting a unit fails validation instead of silently reverting to self
        $this->put(route('users.update', $user->user_id), [
            'username' => $user->username,
            'role_id' => $selfRole->role_id,
            'role_driven' => '0',
            'scope_mode_ui' => 'unit',
            'scope_level' => 'self',
            'scope_unit_id' => '',
            'data_domain' => 'all',
            'is_active' => '1',
        ])->assertSessionHasErrors('scope_unit_id');
    }
}
