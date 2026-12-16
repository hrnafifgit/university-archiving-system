<?php

namespace Tests\Feature;

use App\Events\Realtime\ChangeRequestChanged;
use App\Events\Realtime\DashboardMetricsInvalidated;
use App\Events\Realtime\EmployeeDirectoryChanged;
use App\Events\Realtime\ReferenceDataUpdated;
use App\Events\Realtime\SystemMaintenanceUpdated;
use App\Models\OrganizationalUnit;
use App\Support\Realtime\BroadcastChannelMap;
use App\Support\Realtime\RealtimeDispatcher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeBroadcastTest extends TestCase
{
    use DatabaseTransactions;

    public function test_broadcasting_auth_works_with_app_user_session_and_enforces_scope(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Config::set('broadcasting.connections.reverb.key', 'test-key');
        Config::set('broadcasting.connections.reverb.secret', 'test-secret');
        Config::set('broadcasting.connections.reverb.app_id', '12345');
        Broadcast::purge();
        require base_path('routes/channels.php');

        $admin = $this->actingAsSystemOwner();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$admin->user_id}",
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.audit-logs',
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.users',
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.maintenance',
        ])->assertOk()->assertJsonStructure(['auth']);

        $org = $this->createOrgHierarchy();
        $selfEmp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $selfUser = $this->createScopedUser('self', 'EMPLOYEE_SELF', null, $selfEmp);
        $this->actingAsAppUser($selfUser);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$selfUser->user_id}",
        ])->assertOk();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$admin->user_id}",
        ])->assertForbidden();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.audit-logs',
        ])->assertForbidden();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.employees',
        ])->assertForbidden();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.users',
        ])->assertForbidden();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-domain.maintenance',
        ])->assertForbidden();
    }

    public function test_unit_channel_authorization_restricts_cross_college_access(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Config::set('broadcasting.connections.reverb.key', 'test-key');
        Config::set('broadcasting.connections.reverb.secret', 'test-secret');
        Config::set('broadcasting.connections.reverb.app_id', '12345');
        Broadcast::purge();
        require base_path('routes/channels.php');

        $units = OrganizationalUnit::query()->limit(2)->pluck('organizational_unit_id')->all();
        if (count($units) < 2) {
            $this->markTestSkipped('يتطلب الاختبار وجود وحدتين تنظيميتين على الأقل.');
        }

        $facultyUser = $this->createScopedUser('faculty', 'HR_MANAGER', (string) $units[0]);
        $this->actingAsAppUser($facultyUser);

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-scope.unit.{$units[0]}",
        ])->assertOk();

        $otherUnit = OrganizationalUnit::where('organizational_unit_id', '!=', $units[0])
            ->where(function ($q) use ($units): void {
                $q->whereNull('parent_unit_id')->orWhere('parent_unit_id', '!=', $units[0]);
            })
            ->first();

        if ($otherUnit && ! $facultyUser->canAccessUnit((string) $otherUnit->organizational_unit_id)) {
            $this->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-scope.unit.{$otherUnit->organizational_unit_id}",
            ])->assertForbidden();
        }
    }

    public function test_scoped_live_endpoints_return_expected_json_and_html(): void
    {
        $this->actingAsSystemOwner();

        $this->getJson(route('dashboard.live_data'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'is_self', 'html', 'staff_counts']);

        $this->getJson(route('change_requests.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html', 'mobile_html', 'stats']);

        $this->getJson(route('alerts.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html', 'total_active_count', 'filtered_count']);

        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);
        $this->getJson(route('employees.live_sections', $emp->employee_id))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('employee_id', $emp->employee_id)
            ->assertJsonStructure(['ok', 'employee_id', 'html']);
    }

    public function test_security_headers_csp_allows_same_host_websocket_origin(): void
    {
        $this->actingAsSystemOwner();
        $res = $this->get(route('dashboard'));
        $csp = (string) $res->headers->get('Content-Security-Policy', '');

        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringContainsString('ws://', $csp);
    }

    public function test_realtime_dispatcher_suppresses_bursts_and_broadcast_payload_contains_no_pii(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Event::fake([EmployeeDirectoryChanged::class, DashboardMetricsInvalidated::class, ChangeRequestChanged::class]);

        RealtimeDispatcher::withoutBurst(function (): void {
            RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged('created', 'emp-1'));
            RealtimeDispatcher::dispatch(new DashboardMetricsInvalidated(['employees']));
        });

        Event::assertNotDispatched(EmployeeDirectoryChanged::class);
        Event::assertNotDispatched(DashboardMetricsInvalidated::class);

        $ev = new ChangeRequestChanged('req-1', 'approved', 'applied', 'user-1', 'emp-1', 'unit-1', 'actor-1');
        $payload = $ev->broadcastWith();
        $this->assertArrayNotHasKey('national_id', $payload);
        $this->assertArrayNotHasKey('phone_number', $payload);
        $this->assertSame('req-1', $payload['request_id']);
    }

    public function test_channel_map_builds_frontend_config_without_secrets(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Config::set('broadcasting.connections.reverb.key', 'public-reverb-key');
        Config::set('broadcasting.connections.reverb.secret', 'top-secret-value');

        $admin = $this->actingAsSystemOwner();
        $cfg = BroadcastChannelMap::frontendConfig(request(), $admin);

        $this->assertTrue($cfg['enabled']);
        $this->assertSame('public-reverb-key', $cfg['key']);
        $this->assertNotContains('top-secret-value', $cfg);
        $this->assertContains("user.{$admin->user_id}", $cfg['channels']);
        $this->assertContains('domain.dashboard', $cfg['channels']);
    }

    public function test_changing_employee_unit_dispatches_realtime_event_and_returns_json(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Event::fake([EmployeeDirectoryChanged::class]);

        $this->actingAsSystemOwner();
        $org = $this->createOrgHierarchy();
        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id);

        $this->postJson(route('employees.units.store', $emp->employee_id), [
            'organizational_unit_id' => $org['deptB1']->organizational_unit_id,
            'start_date' => now()->toDateString(),
            'is_primary_unit' => '1',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('employee_id', $emp->employee_id);

        Event::assertDispatched(EmployeeDirectoryChanged::class, function (EmployeeDirectoryChanged $e) use ($emp, $org): bool {
            return $e->employeeId === (string) $emp->employee_id
                && $e->unitId === (string) $org['deptB1']->organizational_unit_id
                && $e->action === 'unit_updated';
        });
    }

    public function test_remaining_domain_live_workspaces_and_mutations_return_json_and_broadcast(): void
    {
        Config::set('broadcasting.default', 'reverb');
        Event::fake([ReferenceDataUpdated::class, SystemMaintenanceUpdated::class]);

        $this->actingAsSystemOwner();

        $this->getJson(route('audit_logs.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonStructure(['html', 'mobile_html', 'audit_stats' => ['total', 'today', 'mutations', 'critical']]);

        $this->getJson(route('users.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html', 'total']);

        $this->getJson(route('master_data.index', ['tab' => 'org_units', 'ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'tab', 'lookup_counts', 'org_tree_html', 'modals_html']);

        $this->getJson(route('archive.index', ['section' => 'tree', 'ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html']);

        $this->getJson(route('maintenance.backups.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html']);

        $this->getJson(route('maintenance.system.index', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html']);

        $this->getJson(route('account.show', ['ajax' => 1]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'html']);

        $this->postJson(route('master_data.grades.store'), [
            'grade_code' => 'LIVE_G99',
            'grade_name_ar' => 'درجة اختبار لحظي',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tab', 'grades');

        Event::assertDispatched(ReferenceDataUpdated::class);

        $this->postJson(route('maintenance.system.run'), [
            'task' => 'alerts_scan',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('task', 'alerts_scan');

        Event::assertDispatched(SystemMaintenanceUpdated::class);
    }
}
