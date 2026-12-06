<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $admin->refresh();
        $this->assertNotEmpty($oldSessionToken);
        $this->assertSame(hash('sha256', $oldSessionToken), $admin->active_session_id);
        $this->get(route('dashboard'))->assertStatus(200);

        // محاكاة دخول جديد من جهاز/متصفح آخر عبر تحديث active_session_id (كما يفعل الدخول الثاني)
        $newSessionId = 'device-2-session-id-999';
        $admin->forceFill(['active_session_id' => $newSessionId])->save();

        // أي طلب لاحق من الجلسة القديمة يُرفض وتُنهى الجلسة مع رسالة واضحة
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');

        $this->assertNull(session('logged_user_id'));

        // طلب JSON من جلسة منتهية يرجع 401
        $this->actingAsAppUser($admin);
        $admin->forceFill(['active_session_id' => $newSessionId])->save();
        $this->getJson(route('dashboard'))
            ->assertStatus(401)
            ->assertJsonPath('message', 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');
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

    public function test_employee_self_is_exempt_and_admin_logout_clears_active_session(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, ['full_name_ar' => 'أ. موظف خدمة ذاتية']);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', $org['deptA1']->organizational_unit_id, $emp);
        $this->assertFalse($selfUser->enforcesSingleActiveSession());

        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);
        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotNull($admin->fresh()->active_session_id);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertNull($admin->fresh()->active_session_id);
    }

    public function test_relogin_over_existing_active_session_logs_session_replaced_audit(): void
    {
        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $admin->forceFill(['active_session_id' => 'previous-open-session-123'])->save();
        $admin->update(['password_hash' => Hash::make('AdminPass123!')]);

        $this->post(route('login.post'), [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotSame('previous-open-session-123', $admin->fresh()->active_session_id);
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
