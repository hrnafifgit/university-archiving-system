<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\SystemCriticalOwner;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class SystemCriticalOwnerService
{
    public function __construct(private readonly UserAccessPolicyService $userAccessPolicy) {}

    public function currentAssignment(): ?SystemCriticalOwner
    {
        return SystemCriticalOwner::query()
            ->with(['user.employee', 'assignedBy.employee'])
            ->whereKey(SystemCriticalOwner::PRIMARY_OWNER_KEY)
            ->first();
    }

    public function assignFromConsole(AppUser $target, string $reason, bool $replace = false): void
    {
        $this->assertEligibleOwner($target);
        $this->assertReason($reason);

        $previousUserId = DB::transaction(function () use ($target, $reason, $replace): ?string {
            $assignment = SystemCriticalOwner::query()
                ->whereKey(SystemCriticalOwner::PRIMARY_OWNER_KEY)
                ->lockForUpdate()
                ->first();

            if ($assignment && ! $replace) {
                throw new LogicException('A critical system owner is already assigned. Use --replace only for an authorized recovery.');
            }

            $previousUserId = $assignment?->user_id;
            if ($assignment) {
                $assignment->update([
                    'user_id' => $target->user_id,
                    'assigned_by_user_id' => null,
                    'reason' => trim($reason),
                    'assigned_at' => now(),
                ]);
            } else {
                SystemCriticalOwner::create([
                    'owner_key' => SystemCriticalOwner::PRIMARY_OWNER_KEY,
                    'user_id' => $target->user_id,
                    'assigned_by_user_id' => null,
                    'reason' => trim($reason),
                    'assigned_at' => now(),
                ]);
            }

            $auditLog = AuditLogService::log(
                $previousUserId ? 'CRITICAL_OWNER_RECOVERED' : 'CRITICAL_OWNER_ASSIGNED',
                'system_critical_owners',
                $target->user_id,
                $previousUserId ? ['previous_user_id' => $previousUserId] : null,
                ['user_id' => $target->user_id, 'reason' => trim($reason), 'source' => 'artisan']
            );
            if (! $auditLog) {
                throw new RuntimeException('The owner assignment was not saved because its audit entry could not be recorded.');
            }

            return $previousUserId;
        });

        $this->invalidateOwnerSessions($previousUserId, (string) $target->user_id);
    }

    public function transfer(AppUser $actor, AppUser $target, string $reason): void
    {
        if (! $actor->isSystemOwner()) {
            throw new LogicException('Only the current critical system owner may transfer this assignment.');
        }

        $this->assertEligibleOwner($target);
        $this->assertReason($reason);

        if ((string) $actor->user_id === (string) $target->user_id) {
            throw new InvalidArgumentException('Choose a different active Super Admin account.');
        }

        $previousUserId = DB::transaction(function () use ($actor, $target, $reason): string {
            $assignment = SystemCriticalOwner::query()
                ->whereKey(SystemCriticalOwner::PRIMARY_OWNER_KEY)
                ->lockForUpdate()
                ->first();

            if (! $assignment || (string) $assignment->user_id !== (string) $actor->user_id) {
                throw new LogicException('The critical owner assignment changed. Refresh and try again.');
            }

            $previousUserId = (string) $assignment->user_id;
            $assignment->update([
                'user_id' => $target->user_id,
                'assigned_by_user_id' => $actor->user_id,
                'reason' => trim($reason),
                'assigned_at' => now(),
            ]);

            $auditLog = AuditLogService::log('CRITICAL_OWNER_TRANSFERRED', 'system_critical_owners', $target->user_id, [
                'user_id' => $previousUserId,
            ], [
                'user_id' => $target->user_id,
                'reason' => trim($reason),
            ]);
            if (! $auditLog) {
                throw new RuntimeException('The owner transfer was not saved because its audit entry could not be recorded.');
            }

            return $previousUserId;
        });

        $this->invalidateOwnerSessions($previousUserId, (string) $target->user_id);
    }

    private function assertEligibleOwner(AppUser $user): void
    {
        if (! $user->is_active || ! $user->hasRole('SUPER_ADMIN')) {
            throw new InvalidArgumentException('The critical owner must be an active user with the SUPER_ADMIN role.');
        }
    }

    private function assertReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new InvalidArgumentException('Provide a reason of at least 10 characters.');
        }
    }

    private function invalidateOwnerSessions(?string $previousUserId, string $targetUserId): void
    {
        $userIds = array_values(array_unique(array_filter([$previousUserId, $targetUserId])));
        foreach ($userIds as $userId) {
            AppUser::forgetAuthCache($userId);
        }
        $this->userAccessPolicy->rotateSecurityTokensForUsers($userIds);
    }
}
