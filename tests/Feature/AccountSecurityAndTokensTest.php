<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSecurityAndTokensTest extends TestCase
{
    use DatabaseTransactions;

    public function test_authenticated_user_can_view_account_center_and_change_password(): void
    {
        $org = $this->createOrgHierarchy();
        $user = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($user);

        $this->get(route('account.show'))
            ->assertStatus(200)
            ->assertSee($user->username)
            ->assertSee('تحديث كلمة المرور');

        // كلمة المرور الحالية الخاطئة تُرفض
        $this->post(route('account.password.update'), [
            'current_password' => 'WrongPass99',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertRedirect();

        $user->refresh();
        $this->assertFalse(Hash::check('NewSecret123', $user->password_hash));

        // كلمة المرور الحالية الصحيحة (secret123 من createScopedUser) تنجح وتوثق بالتدقيق
        $this->post(route('account.password.update'), [
            'current_password' => 'secret123',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertRedirect(route('account.show'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecret123', $user->password_hash));
        $this->assertTrue(AuditLog::where('user_id', $user->user_id)->where('action_code', 'PASSWORD_CHANGED')->exists());
    }

    public function test_users_employees_search_excludes_linked_employees_and_respects_permissions(): void
    {
        $org = $this->createOrgHierarchy();
        $unlinked = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'سالم محسن الباحث', 'employee_number' => 'EMP-9901']);
        $linked = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'سالم محسن المرتبط', 'employee_number' => 'EMP-9902']);
        $linkedUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $linked);

        // مستخدم بدون صلاحية users.create|users.update مرفوض
        $this->actingAsAppUser($linkedUser);
        $this->getJson(route('users.employees_search', ['q' => 'سالم']))->assertStatus(403);

        // مدير النظام يرى غير المرتبط فقط، ويرى المرتبط عند تمرير exclude_user_id
        $admin = $this->createScopedUser('university', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        $this->getJson(route('users.employees_search', ['q' => 'س']))
            ->assertStatus(200)
            ->assertExactJson([]);

        $res = $this->getJson(route('users.employees_search', ['q' => 'سالم']))
            ->assertStatus(200)
            ->json();

        $ids = array_column($res, 'employee_id');
        $this->assertContains($unlinked->employee_id, $ids);
        $this->assertNotContains($linked->employee_id, $ids);

        $resWithSelf = $this->getJson(route('users.employees_search', [
            'q' => 'سالم',
            'exclude_user_id' => $linkedUser->user_id,
        ]))->assertStatus(200)->json();

        $this->assertContains($linked->employee_id, array_column($resWithSelf, 'employee_id'));
    }
}
