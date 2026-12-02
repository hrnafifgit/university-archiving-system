<?php

namespace Tests\Feature;

use App\Models\AppUser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class QuickRoleLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_quick_role_dropdown_appears_and_logs_in_across_roles_in_non_production(): void
    {
        $org = $this->createOrgHierarchy();
        $facUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);

        // افتراضياً يكون الدخول السريع معطلاً حتى في البيئات غير الإنتاجية ما لم يُفعّل صراحةً
        config(['app.allow_quick_login' => false]);
        $this->get(route('login'))
            ->assertStatus(200)
            ->assertDontSee('دخول سريع للتجربة (مؤقت)');
        $this->post(route('login.quick_role'), [
            'target' => 'user:'.$facUser->user_id,
        ])->assertStatus(404);

        config(['app.allow_quick_login' => true]);

        $loginResp = $this->get(route('login'));
        $loginResp->assertStatus(200)
            ->assertSee('دخول سريع للتجربة (مؤقت)')
            ->assertSee($facUser->username);

        // 1. الدخول بحساب موجود مباشرة
        $this->post(route('login.quick_role'), [
            'target' => 'user:'.$facUser->user_id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame($facUser->user_id, session('logged_user_id'));
        $this->assertSame('FACULTY_ADMIN', session('logged_role_code'));

        // تسجيل الخروج ثم تجربة الدخول بدور مدخل بيانات الكلية
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.quick_role'), [
            'target' => 'role:COLLEGE_DATA_ENTRY',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame('COLLEGE_DATA_ENTRY', session('logged_role_code'));
        $this->assertNotNull(AppUser::find(session('logged_user_id')));

        // 2. حتى عند تفعيل الدخول السريع في التطوير يُمنع انتحال دور SUPER_ADMIN
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.quick_role'), [
            'target' => 'role:SUPER_ADMIN',
        ])->assertStatus(403);
    }

    public function test_quick_role_login_is_blocked_in_production(): void
    {
        config(['app.allow_quick_login' => true]);
        app()->detectEnvironment(fn () => 'production');

        $this->get(route('login'))
            ->assertStatus(200)
            ->assertDontSee('دخول سريع للتجربة (مؤقت)');

        $this->post(route('login.quick_role'), [
            '_token' => csrf_token(),
            'target' => 'role:SUPER_ADMIN',
        ])->assertStatus(404);
    }
}
