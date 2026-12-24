<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SingleActiveSessionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_login_from_new_device_invalidates_previous_session(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);

        // الجلسة الأولى (الجهاز القديم)
        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('dashboard'));

        $oldSessionToken = session('logged_session_token');
        $this->assertNotEmpty($oldSessionToken);
        $this->assertSame(hash('sha256', $oldSessionToken), Cache::get("user_active_session:{$admin->user_id}"));
        $this->get(route('dashboard'))->assertStatus(200);

        // محاكاة استبدال الجلسة في الكاش بجلسة الجهاز الثاني
        $newSessionHash = hash('sha256', 'device-2-session-id-999');
        Cache::put("user_active_session:{$admin->user_id}", $newSessionHash, now()->addHours(12));

        // أي طلب لاحق من الجلسة القديمة يُرفض وتُنهى الجلسة مع رسالة واضحة
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');

        $this->assertNull(session('logged_user_id'));

        // طلب JSON من جلسة منتهية يرجع 401
        $this->actingAsAppUser($admin);
        session(['logged_session_token' => $oldSessionToken]);
        Cache::put("user_active_session:{$admin->user_id}", $newSessionHash, now()->addHours(12));
        $this->getJson(route('dashboard'))
            ->assertStatus(401)
            ->assertJsonPath('message', 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');
    }

    public function test_active_device_receives_approval_request_and_can_deny(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);

        // محاكاة وجود جهاز أول نشط الآن
        $device1Hash = hash('sha256', 'device-1-active-token');
        Cache::put("user_active_session:{$admin->user_id}", $device1Hash, now()->addHours(12));
        Cache::put("user_active_session_seen_at:{$admin->user_id}", now()->timestamp, now()->addHours(12));

        // محاولة دخول من الجهاز الثاني
        $resp = $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ]);
        $token = session('pending_login_approval_token');
        $this->assertNotEmpty($token);
        $resp->assertRedirect(route('login.pending', ['token' => $token]));

        // الجهاز الأول ما زال مسجلاً، والجهاز الثاني بانتظار الموافقة
        $this->assertSame($device1Hash, Cache::get("user_active_session:{$admin->user_id}"));
        $this->get(route('login.pending', ['token' => $token]))->assertStatus(200);
        $this->assertTrue(
            AuditLog::where('action_code', 'LOGIN_APPROVAL_REQUESTED')
                ->where('entity_id', $admin->user_id)
                ->exists()
        );

        // محاكاة رفض الجهاز الأول للمحاولة
        $cached = Cache::get("login_approval:{$token}");
        $cached['status'] = 'denied';
        Cache::put("login_approval:{$token}", $cached, now()->addSeconds(60));

        // الجهاز الثاني يرى الرفض ولا يحصل على جلسة
        $this->getJson(route('login.pending.status', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('status', 'denied');
        $this->assertNull(session('logged_user_id'));
        $this->assertSame($device1Hash, Cache::get("user_active_session:{$admin->user_id}"));
    }

    public function test_active_device_approve_transfers_session_to_new_device(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);

        // محاكاة وجود جهاز أول نشط الآن
        $device1Hash = hash('sha256', 'device-1-active-token');
        Cache::put("user_active_session:{$admin->user_id}", $device1Hash, now()->addHours(12));
        Cache::put("user_active_session_seen_at:{$admin->user_id}", now()->timestamp, now()->addHours(12));

        // محاولة دخول من الجهاز الثاني
        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ]);
        $token = session('pending_login_approval_token');
        $this->assertNotEmpty($token);

        // محاكاة موافقة الجهاز الأول
        $cached = Cache::get("login_approval:{$token}");
        $cached['status'] = 'approved';
        Cache::put("login_approval:{$token}", $cached, now()->addSeconds(60));

        // الجهاز الثاني يفحص الحالة فيحصل على الجلسة فوراً
        $this->getJson(route('login.pending.status', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('redirect', $admin->defaultLandingRoute());

        $this->assertSame((string) $admin->user_id, (string) session('logged_user_id'));
        $this->assertNotSame($device1Hash, Cache::get("user_active_session:{$admin->user_id}"));
    }

    public function test_ip_change_during_same_active_session_does_not_logout_admin(): void
    {
        $org = $this->createOrgHierarchy();
        $facAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facAdmin);

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.5'])
            ->get(route('dashboard'))
            ->assertStatus(200);

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.55.99'])
            ->get(route('dashboard'))
            ->assertStatus(200);
    }

    public function test_employee_self_also_enforces_single_active_session_and_admin_logout_clears_active_session(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. موظف خدمة ذاتية']);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $emp);
        $this->assertTrue($selfUser->enforcesSingleActiveSession());

        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);
        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotNull(Cache::get("user_active_session:{$admin->user_id}"));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertNull(Cache::get("user_active_session:{$admin->user_id}"));
    }

    public function test_relogin_over_stale_inactive_session_logs_session_replaced_audit(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $staleHash = hash('sha256', 'previous-open-session-123');
        Cache::put("user_active_session:{$admin->user_id}", $staleHash, now()->addHours(12));
        Cache::put("user_active_session_seen_at:{$admin->user_id}", now()->subMinutes(20)->timestamp, now()->addHours(12));
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);

        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotSame($staleHash, Cache::get("user_active_session:{$admin->user_id}"));
        $this->assertTrue(
            AuditLog::where('action_code', 'SESSION_REPLACED')
                ->where('entity_id', $admin->user_id)
                ->exists()
        );
    }

    public function test_legacy_bcrypt_user_can_login_and_transparently_upgrades_to_argon2id(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $bcryptHash = Hash::driver('bcrypt')->make('LegacyPass123!');
        $admin->forceFill(['password_hash' => $bcryptHash])->save();

        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'LegacyPass123!',
        ])->assertRedirect(route('dashboard'));

        $upgradedHash = $admin->fresh()->password_hash;
        $this->assertStringStartsWith('$argon2id$', $upgradedHash);
    }
}
