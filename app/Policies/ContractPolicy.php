<?php

namespace App\Policies;

use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Services\Authorization\UnifiedAuthorizationService;

class ContractPolicy
{
    public function __construct(private readonly UnifiedAuthorizationService $authorization) {}

    public function create(AppUser $user): bool
    {
        return $this->authorization->allows($user, 'employees.create');
    }

    public function view(AppUser $user, ContractorContract $contract): bool
    {
        return $this->authorization->allows($user, 'employees.view', $contract);
    }

    public function print(AppUser $user, ContractorContract $contract): bool
    {
        if (
            $user->canViewOwnProfile()
            && $user->ownsEmployeeRecord((string) $contract->employee_id)
            && (($contract->is_active ?? true) || $user->isSuperAdmin())
        ) {
            return true;
        }

        return $this->authorization->allows($user, 'employees.view|employees.export', $contract);
    }

    public function update(AppUser $user, ContractorContract $contract): bool
    {
        return $this->authorization->allows($user, 'employees.update', $contract);
    }

    public function delete(AppUser $user, ContractorContract $contract): bool
    {
        return $this->authorization->allows($user, 'employees.delete', $contract);
    }
}
