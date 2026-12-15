<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AppPermission;
use App\Models\AppUser;
use App\Services\EncryptionAtRestService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityIntegrationCoverageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_failed_login_attempts_lock_account_for_15_minutes_and_reset_on_success(): void
    {
        $password = 'StrongPass!2026';
        $user = AppUser::create([
            'username' => 'lock_test_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make($password),
            'is_active' => true,
            'scope_level' => 'self',
            'data_domain' => 'self',
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);

        // 4 محاولات خاطئة لا تقفل الحساب بعد
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'WrongPassword!'.$i,
            ])->assertRedirect();

            $user->refresh();
            $this->assertSame($i, (int) $user->failed_login_attempts);
            $this->assertFalse($user->isLocked());
        }

        // المحاولة الخامسة تقفل الحساب لمدة 15 دقيقة
        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'WrongPassword!5',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame(5, (int) $user->failed_login_attempts);
        $this->assertTrue($user->isLocked());
        $this->assertNotNull($user->locked_until);

        // حتى مع كلمة المرور الصحيحة يُرفض الدخول أثناء القفل
        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => $password,
        ])->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNull(session('logged_user_id'));

        // بعد انتهاء مدة القفل ينجح الدخول وتُصفّر المحاولات (مع تغيير عنوان IP لتجاوز حد throttle:login في الاختبار)
        $user->forceFill(['locked_until' => now()->subMinute()])->save();

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.2'])
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => $password,
            ])->assertRedirect();

        $user->refresh();
        $this->assertSame(0, (int) $user->failed_login_attempts);
        $this->assertNull($user->locked_until);
        $this->assertSame((string) $user->user_id, (string) session('logged_user_id'));
    }

    public function test_direct_permission_deny_overrides_role_and_expired_allow_is_rejected(): void
    {
        $user = $this->createScopedUser('university', 'HR_MANAGER');
        $employeesView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();
        $extraPerm = AppPermission::whereNotIn('permission_code', $user->effectivePermissions())
            ->where('permission_code', 'not like', 'users.%')
            ->where('permission_code', 'not like', 'roles.%')
            ->where('permission_code', 'not like', 'audit_logs.%')
            ->where('permission_code', 'not like', 'master_data.%')
            ->firstOrFail();

        // الدور يمنح employees.view افتراضياً ولا يمنح الصلاحية الإضافية
        $this->assertTrue($user->hasPermission('employees.view'));
        $this->assertFalse($user->hasPermission($extraPerm->permission_code));

        // المنع المباشر (deny) يغلب صلاحية الدور
        $user->directPermissions()->syncWithoutDetaching([
            $employeesView->permission_id => [
                'effect' => 'deny',
                'expires_at' => null,
            ],
        ]);
        AppUser::forgetAuthCache((string) $user->user_id);
        $user = $user->fresh();
        $this->assertFalse($user->hasPermission('employees.view'));

        $this->actingAsAppUser($user);
        $this->getJson(route('employees.index'))->assertStatus(403);

        // الصلاحية المباشرة المنتهية الصلاحية لا تمنح الوصول
        $user->directPermissions()->syncWithoutDetaching([
            $extraPerm->permission_id => [
                'effect' => 'allow',
                'expires_at' => now()->subMinute(),
            ],
        ]);
        AppUser::forgetAuthCache((string) $user->user_id);
        $user = $user->fresh();
        $this->assertFalse($user->hasPermission($extraPerm->permission_code));

        // الصلاحية المباشرة السارية تمنح الوصول
        $user->directPermissions()->syncWithoutDetaching([
            $extraPerm->permission_id => [
                'effect' => 'allow',
                'expires_at' => now()->addDay(),
            ],
        ]);
        AppUser::forgetAuthCache((string) $user->user_id);
        $user = $user->fresh();
        $this->assertTrue($user->hasPermission($extraPerm->permission_code));
    }

    public function test_monthly_alerts_scan_command_persists_alerts_without_duplicates(): void
    {
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar' => 'د. اختبار التقاعد الشهري',
            'first_appointment_date' => now()->subYears(35)->subDays(5)->toDateString(),
        ]);

        $exit1 = Artisan::call('uas:alerts-scan', ['--monthly' => true]);
        $this->assertSame(0, $exit1);

        $sourceKey = 'retirement_35y:'.$emp->employee_id;
        $this->assertSame(1, Alert::where('source_key', $sourceKey)->count());

        // إعادة التشغيل الشهري لا تكرر التنبيه لنفس source_key
        $exit2 = Artisan::call('uas:alerts-scan', ['--monthly' => true]);
        $this->assertSame(0, $exit2);
        $this->assertSame(1, Alert::where('source_key', $sourceKey)->count());
    }

    public function test_encryption_at_rest_roundtrip_and_blind_index_determinism(): void
    {
        $natId = '01010199999';
        $cipher = EncryptionAtRestService::encryptString($natId, 'pii');

        $this->assertNotSame($natId, $cipher);
        $this->assertSame($natId, EncryptionAtRestService::decryptString($cipher, 'pii'));
        $this->assertSame(
            EncryptionAtRestService::blindIndex($natId, 'pii'),
            EncryptionAtRestService::blindIndex($natId, 'pii')
        );
    }
}
