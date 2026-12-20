<?php

namespace App\Services\Authorization;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use Illuminate\Database\Eloquent\Model;

class UnifiedAuthorizationService
{
    public function allows(?AppUser $user, string $permissionCode, ?Model $subject = null): bool
    {
        if (! $user || ! $user->is_active || ! $user->hasPermission($permissionCode)) {
            return false;
        }

        if ($subject === null) {
            return true;
        }

        return match (true) {
            $subject instanceof Employee => Employee::query()
                ->visibleTo($user)
                ->whereKey($subject->getKey())
                ->exists(),
            $subject instanceof Document => Document::query()
                ->visibleTo($user)
                ->whereKey($subject->getKey())
                ->exists(),
            $subject instanceof EmployeeDecision => EmployeeDecision::query()
                ->visibleTo($user)
                ->whereKey($subject->getKey())
                ->exists(),
            $subject instanceof ContractorContract => ContractorContract::query()
                ->visibleTo($user)
                ->whereKey($subject->getKey())
                ->exists(),
            $subject instanceof ChangeRequest => ChangeRequest::query()
                ->visibleTo($user)
                ->whereKey($subject->getKey())
                ->exists(),
            default => false,
        };
    }
}
