<?php

namespace Tests\Feature;

use App\Events\Realtime\AuditLogRecorded;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\DashboardStatisticsService;
use App\Support\DashboardContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLogRealtimeStatisticsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_audit_log_rollup_trigger_keeps_counts_exact_without_scanning_base_table(): void
    {
        $admin = $this->actingAsSystemOwner();

        $before = AuditLogService::getGlobalSummaryStats();
        $exactTotalBefore = DB::table('audit_logs')->count();
        $this->assertSame($exactTotalBefore, $before['total']);

        AuditLogService::log('LOGIN', 'app_users', $admin->user_id, null, ['username' => $admin->username]);
        AuditLogService::log('LOGIN_FAILED', 'app_users', $admin->user_id, null, ['reason' => 'invalid_password'], 'failure');
        AuditLog::create([
            'user_id' => $admin->user_id,
            'action_code' => 'DOCUMENT_DELETE',
            'action_result' => 'denied',
            'entity_name' => 'documents',
            'occurred_at' => now(),
            'ip_address' => '127.0.0.1',
        ]);

        $after = AuditLogService::getGlobalSummaryStats();

        $this->assertSame($before['total'] + 3, $after['total']);
        $this->assertSame($before['today'] + 3, $after['today']);
        $this->assertSame($before['login_ok'] + 1, $after['login_ok']);
        $this->assertSame($before['login_failed'] + 1, $after['login_failed']);
        $this->assertSame($before['critical'] + 2, $after['critical']);
        $this->assertSame(DB::table('audit_logs')->count(), $after['total']);
    }

    public function test_audit_log_invalidation_isolates_audit_cache_from_other_dashboard_modules(): void
    {
        $admin = $this->actingAsSystemOwner();
        $context = DashboardContext::fromUser($admin);

        /** @var DashboardStatisticsService $dashService */
        $dashService = app(DashboardStatisticsService::class);
        $dashService->buildAdminDashboardPayload($context);

        $globalVersionBefore = (int) Cache::get('uas_stats_version', 1);
        $auditVersionBefore = (int) Cache::get(AuditLogService::AUDIT_STATS_VERSION_CACHE_KEY, 1);

        AuditLogService::log('LOGIN', 'app_users', $admin->user_id, null, ['username' => $admin->username]);

        $globalVersionAfter = (int) Cache::get('uas_stats_version', 1);
        $auditVersionAfter = (int) Cache::get(AuditLogService::AUDIT_STATS_VERSION_CACHE_KEY, 1);

        $this->assertSame($globalVersionBefore, $globalVersionAfter);
        $this->assertGreaterThan($auditVersionBefore, $auditVersionAfter);
    }

    public function test_dashboard_live_audit_stats_updates_immediately_after_another_account_logs_in_and_enforces_permissions(): void
    {
        $admin = $this->actingAsSystemOwner();

        $otherUser = AppUser::create([
            'username' => 'other_login_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('Secret123!'),
            'is_active' => true,
            'scope_level' => 'self',
            'data_domain' => 'self',
            'allowed_staff_types' => [],
        ]);

        $initialResponse = $this->getJson(route('dashboard.live_audit_stats'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('enabled', true)
            ->assertJsonStructure(['ok', 'enabled', 'total', 'total_formatted', 'cards' => ['total', 'today', 'loginOk', 'loginFailed'], 'top_actions']);

        $initialTotal = (int) $initialResponse->json('total');

        Config::set('broadcasting.default', 'reverb');
        Cache::forget('uas_rt_throttle:audit_log');
        Event::fake([AuditLogRecorded::class]);

        $logged = AuditLogService::log(
            'LOGIN',
            'app_users',
            $otherUser->user_id,
            null,
            ['username' => $otherUser->username],
            'success',
            $otherUser->user_id
        );

        $this->assertNotNull($logged);

        Event::assertDispatched(AuditLogRecorded::class, static function (AuditLogRecorded $event) use ($logged): bool {
            return $event->actionCode === 'LOGIN'
                && $event->entityName === 'app_users'
                && $event->logId === (string) $logged->audit_log_id;
        });

        $updatedResponse = $this->getJson(route('dashboard.live_audit_stats'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('enabled', true);

        $this->assertSame($initialTotal + 1, (int) $updatedResponse->json('total'));
        $this->assertSame(number_format($initialTotal + 1), $updatedResponse->json('cards.total'));

        $org = $this->createOrgHierarchy();
        $selfEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $selfEmp);
        $this->actingAsAppUser($selfUser);

        $this->getJson(route('dashboard.live_audit_stats'))->assertForbidden();

        // استعادة الجلسة لاختتام نظيف
        $this->actingAsAppUser($admin);
    }

    public function test_audit_logs_index_summary_stats_reflects_rollup_updates_immediately(): void
    {
        $admin = $this->actingAsSystemOwner();

        $beforeResp = $this->getJson(route('audit_logs.index', ['ajax' => 1]))
            ->assertOk();
        $beforeTotal = (int) $beforeResp->json('audit_stats.total');
        $beforeMutations = (int) $beforeResp->json('audit_stats.mutations');

        AuditLogService::log('EMPLOYEE_CREATE', 'employees', null, null, ['note' => 'rollup test'], 'success', $admin->user_id);

        $afterResp = $this->getJson(route('audit_logs.index', ['ajax' => 1]))
            ->assertOk();

        $this->assertSame($beforeTotal + 1, (int) $afterResp->json('audit_stats.total'));
        $this->assertSame($beforeMutations + 1, (int) $afterResp->json('audit_stats.mutations'));
    }
}
