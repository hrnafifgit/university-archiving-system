<?php

namespace Tests\Feature;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\Scopes\ActiveOnlyScope;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SelfRegistrationApprovalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_self_registration_shows_clear_details_and_activates_user_on_approval_and_allows_login(): void
    {
        $suffix = Str::lower(Str::random(6));
        $username = 'new_acc_'.$suffix;
        $fullName = 'مستخدم تجريبي '.$suffix;
        $password = 'StrongPass123';

        // 1. Register using only the main account fields
        $this->post(route('register.post'), [
            'full_name_ar' => $fullName,
            'username' => $username,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $pendingUser = AppUser::withoutGlobalScope(ActiveOnlyScope::class)
            ->where('username', $username)
            ->firstOrFail();

        $this->assertFalse((bool) $pendingUser->is_active);
        $this->assertNull($pendingUser->employee_id);
        $this->assertSame('self', $pendingUser->scope_level);

        // 2. Duplicate username while pending/inactive is rejected
        $this->post(route('register.post'), [
            'full_name_ar' => 'اسم آخر',
            'username' => $username,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertSessionHasErrors('username');

        // 3. Cannot login before approval
        $this->post(route('login.post'), [
            'username' => $username,
            'password' => $password,
        ])->assertSessionHas('error');

        $changeRequest = ChangeRequest::where('target_table', 'app_users')
            ->where('target_record_id', $pendingUser->user_id)
            ->where('request_type', 'accreditation')
            ->firstOrFail();

        // 4. Super Admin inspects details JSON and sees clear account registration info
        $superAdmin = $this->actingAsSuperAdmin();
        $detailsResponse = $this->getJson(route('change_requests.details', $changeRequest->request_id))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.is_account_registration', true)
            ->assertJsonPath('data.request_type', 'طلب إنشاء حساب جديد')
            ->assertJsonPath('data.category', 'حسابات المستخدمين')
            ->assertJsonPath('data.requester_info.name', $fullName)
            ->assertJsonPath('data.target_info.username', $username);

        $changes = $detailsResponse->json('data.changes');
        $fields = array_column($changes, 'field');
        $this->assertContains('full_name_ar', $fields);
        $this->assertContains('username', $fields);

        // 5. Super Admin approves request -> user becomes active
        WorkflowService::processApproval(
            $changeRequest,
            $superAdmin,
            'approved',
            'system',
            'اعتماد الحساب الجديد'
        );

        $this->assertSame('applied', $changeRequest->fresh()->status);

        $activatedUser = AppUser::where('user_id', $pendingUser->user_id)->first();
        $this->assertNotNull($activatedUser, 'Newly approved user must be visible under ActiveOnlyScope');
        $this->assertTrue((bool) $activatedUser->is_active);

        // 6. Newly approved user can now log in
        $this->post(route('logout'));
        $loginResponse = $this->post(route('login.post'), [
            'username' => $username,
            'password' => $password,
        ]);
        $loginResponse->assertRedirect(route('account.show'));
        $this->assertSame($pendingUser->user_id, session('logged_user_id'));
    }
}
