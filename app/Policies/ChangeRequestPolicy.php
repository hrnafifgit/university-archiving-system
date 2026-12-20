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
        return $this->authorization->allows($user, 'change_requests.view', $changeRequest);
    }

    public function create(AppUser $user): bool
    {
        return $this->authorization->allows($user, 'change_requests.create');
    }

    public function update(AppUser $user, ChangeRequest $changeRequest): bool
    {
        return $this->authorization->allows($user, 'change_requests.create', $changeRequest)
            && ((string) $changeRequest->requested_by_user_id === (string) $user->user_id || $user->isSuperAdmin());
    }

    public function approve(AppUser $user, ChangeRequest $changeRequest): bool
    {
        return (string) $changeRequest->requested_by_user_id !== (string) $user->user_id
            && $this->authorization->allows($user, 'change_requests.approve', $changeRequest);
    }
}
