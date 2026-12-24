<?php

namespace Tests\Feature;

use App\Models\AppRole;
use App\Models\AppUser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserEmployeeLinkSearchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employees_search_shows_linked_and_unlinked_employees_with_link_metadata(): void
    {
        $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $token = 'اختبارربط'.substr(bin2hex(random_bytes(3)), 0, 6);

        $unlinked = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => "غير مرتبط {$token}",
            'first_name_ar' => 'غير',
            'last_name_ar' => $token,
        ], 'academic');

        $linkedActive = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => "مرتبط نشط {$token}",
            'first_name_ar' => 'مرتبط',
            'last_name_ar' => $token,
        ], 'academic');
        $activeAccount = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $linkedActive, 'self');

        $linkedInactive = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => "مرتبط معطل {$token}",
            'first_name_ar' => 'مرتبط',
            'last_name_ar' => $token,
        ], 'academic');
        $inactiveAccount = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $linkedInactive, 'self');
        $inactiveAccount->forceFill(['is_active' => false])->save();

        $res = $this->getJson(route('users.employees_search', ['q' => $token]));
        $res->assertOk();

        $items = collect($res->json())->keyBy('employee_id');

        $this->assertTrue($items->has($unlinked->employee_id));
        $this->assertFalse($items->get($unlinked->employee_id)['is_linked']);
        $this->assertNull($items->get($unlinked->employee_id)['linked_username']);

        $this->assertTrue($items->has($linkedActive->employee_id));
        $this->assertTrue($items->get($linkedActive->employee_id)['is_linked']);
        $this->assertSame($activeAccount->username, $items->get($linkedActive->employee_id)['linked_username']);
        $this->assertTrue($items->get($linkedActive->employee_id)['linked_user_is_active']);

        $this->assertTrue($items->has($linkedInactive->employee_id));
        $this->assertTrue($items->get($linkedInactive->employee_id)['is_linked']);
        $this->assertSame($inactiveAccount->username, $items->get($linkedInactive->employee_id)['linked_username']);
        $this->assertFalse($items->get($linkedInactive->employee_id)['linked_user_is_active']);

        // When editing the active user, their own linked employee should be selectable.
        $editRes = $this->getJson(route('users.employees_search', [
            'q' => $token,
            'exclude_user_id' => $activeAccount->user_id,
        ]));
        $editRes->assertOk();
        $editItems = collect($editRes->json())->keyBy('employee_id');
        $this->assertFalse($editItems->get($linkedActive->employee_id)['is_linked']);
        $this->assertTrue($editItems->get($linkedInactive->employee_id)['is_linked']);
    }

    public function test_store_and_update_reject_linking_employee_already_linked_to_another_user(): void
    {
        $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();

        $employee = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [], 'academic');
        $existingUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $employee, 'self');
        $otherUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, null, 'self');
        $selfRoleId = AppRole::where('role_code', 'EMPLOYEE_SELF')->value('role_id');

        $expectedMsg = 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.';

        $storeRes = $this->postJson(route('users.store'), [
            'username' => 'dup_link_'.substr(bin2hex(random_bytes(3)), 0, 6),
            'password' => 'StrongPass123',
            'role_id' => $selfRoleId,
            'scope_level' => 'self',
            'data_domain' => 'self',
            'employee_id' => $employee->employee_id,
        ]);
        $storeRes->assertStatus(422)
            ->assertJsonValidationErrors(['employee_id']);
        $this->assertSame($expectedMsg, $storeRes->json('errors.employee_id.0'));

        $updateRes = $this->putJson(route('users.update', $otherUser->user_id), [
            'username' => $otherUser->username,
            'role_id' => $selfRoleId,
            'scope_level' => 'self',
            'data_domain' => 'self',
            'employee_id' => $employee->employee_id,
            'is_active' => true,
        ]);
        $updateRes->assertStatus(422)
            ->assertJsonValidationErrors(['employee_id']);
        $this->assertSame($expectedMsg, $updateRes->json('errors.employee_id.0'));

        // Database unique constraint directly rejects duplicate employee_id even bypassing validation.
        $this->expectException(QueryException::class);
        AppUser::create([
            'username' => 'direct_db_dup_'.substr(bin2hex(random_bytes(3)), 0, 6),
            'password_hash' => Hash::make('StrongPass123'),
            'scope_level' => 'self',
            'data_domain' => 'self',
            'employee_id' => $existingUser->employee_id,
            'is_active' => true,
        ]);
    }
}
