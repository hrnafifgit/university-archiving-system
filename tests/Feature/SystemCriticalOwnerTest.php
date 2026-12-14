<?php

namespace Tests\Feature;

use App\Models\SystemCriticalOwner;
use App\Services\SystemCriticalOwnerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class SystemCriticalOwnerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_non_owner_super_admin_is_denied_sensitive_interfaces_and_deletes(): void
    {
        $ordinaryAdmin = $this->createScopedUser('university', 'SUPER_ADMIN');
        $this->actingAsAppUser($ordinaryAdmin);

        $this->get(route('users.index'))->assertForbidden();
        $this->delete(route('employees.destroy', (string) Str::uuid()))->assertForbidden();
        $this->get(route('audit_logs.index'))->assertForbidden();
        $this->get(route('maintenance.system.index'))->assertForbidden();
    }

    public function test_assigned_owner_can_open_management_screen_but_cannot_delete_own_account(): void
    {
        SystemCriticalOwner::query()->delete();
        $owner = $this->createScopedUser('university', 'SUPER_ADMIN');
        app(SystemCriticalOwnerService::class)->assignFromConsole($owner, 'Initial owner for feature tests.');
        $this->actingAsAppUser($owner);

        $this->get(route('users.index'))->assertOk();
        $this->delete(route('users.destroy', $owner->user_id))->assertForbidden();
        $this->post(route('users.toggle', $owner->user_id))->assertForbidden();

        $owner->refresh();
        $this->assertModelExists($owner);
        $this->assertTrue((bool) $owner->is_active);
    }

    public function test_owner_transfer_changes_the_unique_assignment(): void
    {
        SystemCriticalOwner::query()->delete();
        $owner = $this->createScopedUser('university', 'SUPER_ADMIN');
        $successor = $this->createScopedUser('university', 'SUPER_ADMIN');
        $ownerService = app(SystemCriticalOwnerService::class);
        $ownerService->assignFromConsole($owner, 'Initial owner for feature tests.');

        $ownerService->transfer($owner, $successor, 'Scheduled administrator succession.');

        $this->assertDatabaseHas('system_critical_owners', [
            'owner_key' => SystemCriticalOwner::PRIMARY_OWNER_KEY,
            'user_id' => $successor->user_id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action_code' => 'CRITICAL_OWNER_TRANSFERRED',
            'entity_id' => $successor->user_id,
        ]);
        $this->assertFalse($owner->fresh()->isSystemOwner());
        $this->assertTrue($successor->fresh()->isSystemOwner());
    }

    public function test_owner_transfer_rejects_an_account_without_super_admin_role(): void
    {
        SystemCriticalOwner::query()->delete();
        $owner = $this->createScopedUser('university', 'SUPER_ADMIN');
        $regularUser = $this->createScopedUser('faculty', 'FACULTY_ADMIN');
        $ownerService = app(SystemCriticalOwnerService::class);
        $ownerService->assignFromConsole($owner, 'Initial owner for feature tests.');

        try {
            $ownerService->transfer($owner, $regularUser, 'Scheduled administrator succession.');
            $this->fail('Expected transfer to non-super-admin account to throw.');
        } catch (InvalidArgumentException|LogicException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertDatabaseHas('system_critical_owners', [
            'owner_key' => SystemCriticalOwner::PRIMARY_OWNER_KEY,
            'user_id' => $owner->user_id,
        ]);
        $this->assertDatabaseMissing('system_critical_owners', ['user_id' => $regularUser->user_id]);
    }

    public function test_console_assignment_refuses_a_second_initial_owner(): void
    {
        SystemCriticalOwner::query()->delete();
        $owner = $this->createScopedUser('university', 'SUPER_ADMIN');
        $otherAdmin = $this->createScopedUser('university', 'SUPER_ADMIN');
        $ownerService = app(SystemCriticalOwnerService::class);
        $ownerService->assignFromConsole($owner, 'Initial owner for feature tests.');

        $this->expectException(LogicException::class);
        $ownerService->assignFromConsole($otherAdmin, 'Attempted duplicate initial assignment.');
    }
}
