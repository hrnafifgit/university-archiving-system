<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AppointingAuthority;
use App\Models\AppPermission;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\OperationalAlertService;
use App\Support\TotpAuthenticator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class StrategicPlan1FoundationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_appointing_authorities_schema_and_employee_relationship(): void
    {
        $this->assertTrue(Schema::hasTable('appointing_authorities'));
        $this->assertTrue(Schema::hasColumn('employees', 'appointing_authority_id'));
        $this->assertFalse(Schema::hasColumn('employees', 'initial_appointing_entity'));

        $admin = $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $authority = AppointingAuthority::firstOrCreate(
            ['name_ar' => 'رئاسة مجلس الوزراء - اختبار '.Str::random(5)],
            ['is_active' => true]
        );

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'appointing_authority_id' => $authority->appointing_authority_id,
        ]);

        $this->assertEquals($authority->appointing_authority_id, $emp->fresh()->appointingAuthority?->appointing_authority_id);

        $this->actingAsAppUser($admin);
        $this->get(route('master_data.index', ['tab' => 'appointing_authorities']))
            ->assertStatus(200);
    }

    public function test_alerts_monthly_scan_and_status_lifecycle(): void
    {
        $admin = $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'first_appointment_date' => now()->subYears(35)->addDays(15)->toDateString(),
        ]);

        $targetUser = $this->createScopedUser('university', 'HR_MANAGER');
        $perm = AppPermission::where('permission_code', 'employees.export')->firstOrFail();
        $targetUser->directPermissions()->sync([
            $perm->permission_id => [
                'effect' => 'allow',
                'expires_at' => now()->addDays(5),
            ],
        ]);

        $result = app(OperationalAlertService::class)->scanMonthlyPersistedAlerts();
        $this->assertGreaterThan(0, $result['upserted']);

        $retirementAlert = Alert::where('employee_id', $emp->employee_id)
            ->where('alert_type', Alert::TYPE_RETIREMENT_35Y)
            ->first();
        $this->assertNotNull($retirementAlert);
        $this->assertEquals('open', $retirementAlert->status);

        $permAlert = Alert::where('source_key', 'perm_expiring:'.$targetUser->user_id.':'.$perm->permission_id)->first();
        $this->assertNotNull($permAlert);

        $this->actingAsAppUser($admin);
        $this->get(route('alerts.index', ['alert_type' => Alert::TYPE_RETIREMENT_35Y, 'status' => 'open']))
            ->assertStatus(200);

        $this->post(route('alerts.status.update', $retirementAlert->alert_id), ['status' => 'in_progress'])
            ->assertRedirect();

        $retirementAlert->refresh();
        $this->assertEquals('in_progress', $retirementAlert->status);
        $this->assertEquals($admin->user_id, $retirementAlert->handled_by_user_id);
        $this->assertNotNull($retirementAlert->handled_at);

        $this->post(route('alerts.status.update', $retirementAlert->alert_id), ['status' => 'resolved'])
            ->assertRedirect();

        $this->assertEquals('resolved', $retirementAlert->fresh()->status);
    }

    public function test_audit_logs_action_result_login_tracking_and_most_active_view(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->assertTrue(Schema::hasColumn('audit_logs', 'action_result'));

        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $user = $this->createScopedUser('university', 'HR_MANAGER', null, $emp);
        $user->forceFill(['password_hash' => Hash::make('StrongPass123')])->save();

        // محاولة دخول فاشلة
        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'WrongPassword1',
        ])->assertRedirect();

        $failedLog = AuditLog::where('user_id', $user->user_id)
            ->where('action_code', 'LOGIN_FAILED')
            ->latest('occurred_at')
            ->first();
        $this->assertNotNull($failedLog);
        $this->assertEquals('failure', $failedLog->action_result);

        // حركة ناجحة عبر AuditLogService
        AuditLogService::log('UPDATE_EMPLOYEE', 'employees', $emp->employee_id, null, ['test' => true], 'success', $user->user_id);

        $viewRow = DB::table('v_most_active_employees')
            ->where('employee_id', $emp->employee_id)
            ->first();
        $this->assertNotNull($viewRow);
        $this->assertGreaterThanOrEqual(2, (int) $viewRow->total_actions);
        $this->assertGreaterThanOrEqual(1, (int) $viewRow->failed_actions);

        $admin = $this->actingAsSystemOwner();
        $this->actingAsAppUser($admin);
        $this->get(route('audit_logs.index', ['action_result' => 'failure']))
            ->assertStatus(200)
            ->assertSee('فاشلة');
    }

    public function test_app_users_lockout_timeout_force_password_change_and_two_factor(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $admin = $this->actingAsSystemOwner();
        $user = $this->createScopedUser('university', 'HR_MANAGER');
        $user->forceFill([
            'password_hash' => Hash::make('InitialPass123'),
            'force_password_change' => true,
            'session_timeout_minutes' => 5,
        ])->save();

        // 1. إلزام تغيير كلمة المرور عند الجلسة النشطة ثم تحديثها
        $this->actingAsAppUser($user);
        $this->get(route('dashboard'))
            ->assertRedirect(route('account.show'));

        $this->post(route('account.password.update'), [
            'current_password' => 'InitialPass123',
            'password' => 'RotatedPass456',
            'password_confirmation' => 'RotatedPass456',
        ])->assertRedirect(route('account.show'));

        $user->refresh();
        $this->assertFalse((bool) $user->force_password_change);
        $this->assertNotNull($user->password_changed_at);

        // 2. التحقق من انتهاء مهلة الجلسة بالخمول
        $this->actingAsAppUser($user);
        $this->session(['logged_last_activity_at' => now()->subMinutes(10)->timestamp]);
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));

        // 3. تفعيل 2FA والتحقق منه عند الدخول
        $secret = TotpAuthenticator::generateSecret();
        $code = TotpAuthenticator::codeAt($secret);
        $this->actingAsAppUser($user);
        $this->session(['pending_2fa_setup_secret' => $secret]);
        $this->post(route('account.2fa.enable'), ['code' => $code])
            ->assertRedirect(route('account.show'));

        $this->assertTrue((bool) $user->fresh()->two_factor_enabled);

        // تسجيل دخول بكلمة مرور صحيحة يحول إلى تحدي 2FA
        $this->flushSession();
        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'RotatedPass456',
        ])->assertRedirect(route('auth.2fa.show'));

        $this->post(route('auth.2fa.verify'), ['code' => TotpAuthenticator::codeAt($secret)])
            ->assertRedirect();
        $this->assertEquals($user->user_id, session('logged_user_id'));

        // 4. قفل الحساب بعد 5 محاولات فاشلة ثم فك القفل من المدير
        $this->flushSession();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.post'), [
                'username' => $user->username,
                'password' => 'WrongPass999',
            ])->assertRedirect();
        }
        $this->assertTrue($user->fresh()->isLocked());

        // حتى كلمة المرور الصحيحة تمنع الدخول أثناء القفل
        $this->post(route('login.post'), [
            'username' => $user->username,
            'password' => 'RotatedPass456',
        ])->assertRedirect();
        $this->assertNull(session('logged_user_id'));

        $this->actingAsAppUser($admin);
        $this->post(route('users.unlock', $user->user_id))
            ->assertRedirect();
        $this->assertFalse($user->fresh()->isLocked());
        $this->assertEquals(0, (int) $user->fresh()->failed_login_attempts);
    }

    public function test_user_permissions_expiry_and_deny_overrides_role(): void
    {
        $admin = $this->actingAsSystemOwner();
        $user = $this->createScopedUser('university', 'ARCHIVE_OFFICER');

        $exportEmpPerm = AppPermission::where('permission_code', 'employees.export')->firstOrFail();
        $deleteArchivePerm = AppPermission::where('permission_code', 'archive.delete')->firstOrFail();

        $this->assertTrue($user->hasPermission('archive.delete'));
        $this->assertFalse($user->hasPermission('employees.export'));
        $this->assertTrue($user->hasPermission('archive.view'));

        $this->actingAsAppUser($admin);
        $this->post(route('users.direct_permissions.update', $user->user_id), [
            'permissions' => [$exportEmpPerm->permission_id],
            'deny_permissions' => [$deleteArchivePerm->permission_id],
            'permission_expires' => [
                $exportEmpPerm->permission_id => now()->addDays(3)->toDateString(),
            ],
        ])->assertRedirect();

        $fresh = $user->fresh(['roles.permissions', 'directPermissions']);
        $this->assertTrue($fresh->hasPermission('employees.export'));
        $this->assertFalse($fresh->hasPermission('archive.delete')); // deny يتغلب على الدور
        $this->assertTrue($fresh->hasPermission('archive.view'));

        $fresh->directPermissions()->updateExistingPivot($exportEmpPerm->permission_id, [
            'expires_at' => now()->subMinute(),
        ]);
        AppUser::forgetAuthCache($fresh->user_id);

        $expiredFresh = $user->fresh(['roles.permissions', 'directPermissions']);
        $this->assertFalse($expiredFresh->hasPermission('employees.export'));
        $this->assertFalse($expiredFresh->hasPermission('archive.delete'));
    }
}
