<?php

namespace App\Policies;

use App\Models\AppUser;
use App\Models\EmployeeDecision;
use App\Services\Authorization\UnifiedAuthorizationService;

class EmployeeDecisionPolicy
{
    public function __construct(private readonly UnifiedAuthorizationService $authorization) {}

    public function view(AppUser $user, EmployeeDecision $decision): bool
    {
        return $this->authorization->allows($user, 'decisions.view', $decision);
    }

    public function create(AppUser $user): bool
    {
        return $this->authorization->allows($user, 'decisions.create');
    }

    public function update(AppUser $user, EmployeeDecision $decision): bool
    {
        return $this->authorization->allows($user, 'decisions.update', $decision);
    }

    public function delete(AppUser $user, EmployeeDecision $decision): bool
    {
        return $this->authorization->allows($user, 'decisions.delete', $decision);
    }
}
