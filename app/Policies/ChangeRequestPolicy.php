<?php

namespace App\Policies;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Services\Authorization\UnifiedAuthorizationService;

class ChangeRequestPolicy
{
    public function __construct(private readonly UnifiedAuthorizationService $authorization) {}

    public function view(AppUser $user, ChangeRequest $changeRequest): bool
    {
        if (
            $user->canViewOwnProfile()
            && (
                (string) $changeRequest->requested_by_user_id === (string) $user->user_id
                || $user->ownsEmployeeRecord((string) $changeRequest->employee_id)
            )
        ) {
            return true;
        }

        return $this->authorization->allows($user, 'change_requests.view', $changeRequest);
    }

    public function create(AppUser $user): bool
    {
        return $user->isSuperAdmin()
            || $user->canRequestOwnProfileUpdate()
            || $this->authorization->allows($user, 'employees.create|employees.update|archive.create|archive.update|decisions.create|decisions.update');
    }

    public function update(AppUser $user, ChangeRequest $changeRequest): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ((string) $changeRequest->requested_by_user_id !== (string) $user->user_id) {
            return false;
        }

        if ($changeRequest->employee) {
            return $user->canSubmitChangeRequestFor(
                $changeRequest->employee,
                $changeRequest->target_table,
                $changeRequest->change_category
            );
        }

        return $user->hasPermission('employees.create|employees.update');
    }

    public function approve(AppUser $user, ChangeRequest $changeRequest): bool
    {
        return (string) $changeRequest->requested_by_user_id !== (string) $user->user_id
            && $this->authorization->allows($user, 'change_requests.approve', $changeRequest);
    }
}
