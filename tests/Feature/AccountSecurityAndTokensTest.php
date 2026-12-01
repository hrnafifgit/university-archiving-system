<?php

namespace Tests\Feature;

use App\Models\ApiToken;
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

    public function test_user_can_issue_and_revoke_personal_api_tokens_and_cannot_revoke_others(): void
    {
        $org = $this->createOrgHierarchy();
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id);
        $this->actingAsAppUser($selfUser);

        // مستخدم self لا يمكنه ترقية الرمز إلى read,write حتى لو أرسل ذلك
        $resp = $this->post(route('account.tokens.store'), [
            'token_name' => 'My Personal Script',
            'abilities' => 'read,write',
            'expires_days' => 30,
        ])->assertRedirect(route('account.show'))
            ->assertSessionHas('plain_api_token');

        $plainToken = session('plain_api_token');
        $this->assertNotEmpty($plainToken);

        $tokenRecord = ApiToken::where('user_id', $selfUser->user_id)->firstOrFail();
        $this->assertSame('read', $tokenRecord->abilities);

        // استخدام الرمز الصادر للتحقق من /api/v1/me
        $this->withHeaders(['Authorization' => 'Bearer '.$plainToken])
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.username', $selfUser->username);

        // منع مستخدم آخر من إلغاء رمز لا يملكه
        $otherUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($otherUser);
        $this->delete(route('account.tokens.destroy', $tokenRecord->token_id))
            ->assertStatus(404);

        // المالك يلغي الرمز بنجاح ويصبح مرفوضاً في API
        $this->actingAsAppUser($selfUser);
        $this->delete(route('account.tokens.destroy', $tokenRecord->token_id))
            ->assertRedirect(route('account.show'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('api_tokens', ['token_id' => $tokenRecord->token_id]);
        $this->withHeaders(['Authorization' => 'Bearer '.$plainToken])
            ->getJson('/api/v1/me')
            ->assertStatus(401);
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
