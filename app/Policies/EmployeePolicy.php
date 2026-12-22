<?php

namespace App\Policies;

use App\Models\AppUser;
use App\Models\Employee;
use App\Services\Authorization\UnifiedAuthorizationService;

class EmployeePolicy
{
    public function __construct(private readonly UnifiedAuthorizationService $authorization) {}

    public function viewOwnProfile(AppUser $user, Employee $employee): bool
    {
        return $user->canViewOwnProfile()
            && $user->ownsEmployeeRecord((string) $employee->employee_id)
            && ($employee->is_active || $user->isSuperAdmin());
    }

    public function view(AppUser $user, Employee $employee): bool
    {
        if ($this->viewOwnProfile($user, $employee)) {
            return true;
        }

        return $this->authorization->allows($user, 'employees.view', $employee);
    }

    public function create(AppUser $user): bool
    {
        return $this->authorization->allows($user, 'employees.create');
    }

    public function createDocument(AppUser $user, Employee $employee, bool $confidential = false): bool
    {
        return $this->authorization->allows($user, 'archive.create', $employee)
            && (! $confidential || $user->isSuperAdmin());
    }

    public function createDecision(AppUser $user, Employee $employee): bool
    {
        return $this->authorization->allows($user, 'decisions.create', $employee);
    }

    public function createContract(AppUser $user, Employee $employee): bool
    {
        return $employee->isHourly()
            && $this->authorization->allows($user, 'employees.create', $employee);
    }

    public function createChangeRequest(AppUser $user, Employee $employee, ?string $targetTable = null, ?string $category = null): bool
    {
        return $user->canSubmitChangeRequestFor($employee, $targetTable, $category);
    }

    public function update(AppUser $user, Employee $employee): bool
    {
        return $this->authorization->allows($user, 'employees.update', $employee);
    }

    public function delete(AppUser $user, Employee $employee): bool
    {
        return $this->authorization->allows($user, 'employees.delete', $employee);
    }

    public function export(AppUser $user, Employee $employee): bool
    {
        return $this->authorization->allows($user, 'employees.export', $employee);
    }

    public function downloadArchive(AppUser $user, Employee $employee): bool
    {
        if ($this->viewOwnProfile($user, $employee)) {
            return true;
        }

        return $this->authorization->allows($user, 'archive.view|employees.export', $employee);
    }

    public function printContract(AppUser $user, Employee $employee): bool
    {
        if ($this->viewOwnProfile($user, $employee)) {
            return true;
        }

        return $this->authorization->allows($user, 'employees.view|employees.export', $employee);
    }
}
