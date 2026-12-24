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

        // نفس المتصفح (نفس الكوكي): 4 محاولات خاطئة لا تحظر بعد، وتعرض المحاولات المتبقية
        $browser1Cookie = ['uas_login_client_id' => (string) Str::uuid()];
        for ($i = 1; $i <= 4; $i++) {
            $this->withCookies($browser1Cookie)
                ->post(route('login.post'), [
                    'username' => $user->username,
                    'password' => 'WrongPassword!'.$i,
                ])->assertRedirect()
                ->assertSessionHas('login_remaining_attempts', 5 - $i);

            $user->refresh();
            $this->assertFalse($user->isLocked());
        }

        // المحاولة الخامسة تحظر هذا المتصفح لمدة 3 دقائق (وليس الحساب!)
        $resp = $this->withCookies($browser1Cookie)
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'WrongPassword!5',
            ]);
        $resp->assertRedirect()->assertSessionHas('login_lockout_until');
        $firstLockTs = (int) session('login_lockout_until');
        $this->assertGreaterThanOrEqual(now()->timestamp + 170, $firstLockTs);
        $this->assertLessThanOrEqual(now()->timestamp + 190, $firstLockTs);

        // الحساب نفسه ليس محظوراً
        $user->refresh();
        $this->assertFalse($user->isLocked());
        $this->assertNull($user->locked_until);

        // نفس المتصفح المحظور يُرفض حتى مع كلمة المرور الصحيحة
        $this->withCookies($browser1Cookie)
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => $password,
            ])->assertRedirect()
            ->assertSessionHas('login_lockout_until');
        $this->assertNull(session('logged_user_id'));

        // متصفح آخر (كوكي مختلف) يستطيع الدخول فوراً بكلمة المرور الصحيحة
        $browser2Cookie = ['uas_login_client_id' => (string) Str::uuid()];
        $this->withCookies($browser2Cookie)
            ->post(route('login.post'), [
                'username' => $user->username,
                'password' => $password,
            ])->assertRedirect();

        $user->refresh();
        $this->assertSame(0, (int) $user->failed_login_attempts);
        $this->assertSame((string) $user->user_id, (string) session('logged_user_id'));

        // التحقق من مضاعفة مدة الحظر (3 ثم 6 دقائق) على متصفح ثالث
        session()->flush();
        $browser3Cookie = ['uas_login_client_id' => (string) Str::uuid()];
        for ($i = 1; $i <= 5; $i++) {
            $this->withCookies($browser3Cookie)->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'Bad1!'.$i,
            ]);
        }
        $lockKey3 = 'uas_login_browser_lock:'.hash('sha256', strtolower($user->username).'|cid:'.$browser3Cookie['uas_login_client_id']);
        $state3 = \Illuminate\Support\Facades\Cache::get($lockKey3);
        $this->assertSame(1, $state3['lock_level']);
        $state3['locked_until'] = now()->timestamp - 1;
        \Illuminate\Support\Facades\Cache::put($lockKey3, $state3, now()->addHours(24));

        for ($i = 1; $i <= 5; $i++) {
            $this->withCookies($browser3Cookie)->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'Bad2!'.$i,
            ]);
        }
        $secondLockTs = (int) session('login_lockout_until');
        $this->assertGreaterThanOrEqual(now()->timestamp + 350, $secondLockTs);
        $this->assertLessThanOrEqual(now()->timestamp + 370, $secondLockTs);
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

    public function test_direct_permission_deny_overrides_super_admin_and_is_removed_from_effective_permissions(): void
    {
        $user = $this->createScopedUser('university', 'SUPER_ADMIN');
        $employeesView = AppPermission::where('permission_code', 'employees.view')->firstOrFail();

        $user->directPermissions()->syncWithoutDetaching([
            $employeesView->permission_id => [
                'effect' => 'deny',
                'expires_at' => null,
            ],
        ]);
        $user = $user->fresh(['roles.permissions', 'directPermissions']);

        $this->assertFalse($user->hasPermission('employees.view'));
        $this->assertNotContains('employees.view', $user->effectivePermissions());
    }

    public function test_inactive_super_admin_has_no_permissions(): void
    {
        $user = $this->createScopedUser('university', 'SUPER_ADMIN');
        $user->forceFill(['is_active' => false])->save();
        $user = $user->fresh(['roles.permissions', 'directPermissions']);

        $this->assertFalse($user->hasPermission('employees.view'));
        $this->assertFalse($user->hasPermission('employees.view|dashboard.view'));
    }

    public function test_sensitive_web_read_routes_require_permissions(): void
    {
        $user = $this->createScopedUser('university', 'HR_MANAGER');
        $deniedCodes = [
            'employees.view',
            'employees.export',
            'archive.view',
            'reports.view',
            'dashboard.view',
            'decisions.view',
            'change_requests.view',
            'employees.update',
            'change_requests.approve',
            'archive.update',
            'decisions.update',
        ];
        $denyPermissions = [];
        foreach (AppPermission::whereIn('permission_code', $deniedCodes)->get() as $permission) {
            $denyPermissions[$permission->permission_id] = [
                'effect' => 'deny',
                'expires_at' => null,
            ];
        }
        $user->directPermissions()->syncWithoutDetaching($denyPermissions);
        AppUser::forgetAuthCache((string) $user->user_id);
        $this->actingAsAppUser($user->fresh(['roles.permissions', 'directPermissions']));

        $employeeId = (string) Str::uuid();
        $documentId = (string) Str::uuid();
        $versionId = (string) Str::uuid();

        $this->getJson(route('employees.show', $employeeId))->assertForbidden();
        $this->getJson(route('employees.live_sections', $employeeId))->assertForbidden();
        $this->getJson(route('employees.documents.zip', $employeeId))->assertForbidden();
        $this->getJson(route('archive.viewer_meta', $documentId))->assertForbidden();
        $this->getJson(route('archive.preview', $versionId))->assertForbidden();
        $this->getJson(route('archive.download', $versionId))->assertForbidden();
        $this->getJson(route('alerts.summary'))->assertForbidden();
        $this->postJson(route('alerts.dismiss'), ['alert_key' => 'test'])->assertForbidden();
        $this->postJson(route('alerts.reset'))->assertForbidden();
        $this->postJson(route('alerts.status.update', (string) Str::uuid()), ['status' => 'open'])->assertForbidden();
        $this->getJson(route('activity_notifications.index'))->assertForbidden();
        $this->getJson(route('activity_notifications.summary'))->assertForbidden();
        $this->postJson(route('activity_notifications.mark_read'), ['tab' => 'employees'])->assertForbidden();
    }

    public function test_inactive_loaded_role_grants_neither_role_membership_nor_permissions(): void
    {
        $user = $this->createScopedUser('university', 'HR_MANAGER');
        $role = $user->roles->firstOrFail();
        $role->forceFill(['is_active' => false])->save();
        $user = $user->fresh(['roles.permissions', 'directPermissions']);

        $this->assertFalse($user->hasRole('HR_MANAGER'));
        $this->assertFalse($user->hasPermission('employees.view'));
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
