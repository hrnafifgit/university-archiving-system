<?php

namespace App\Http\Requests\Concerns;

use App\Models\AppUser;
use App\Models\Employee;

trait AuthorizesEmployeeScopeRequest
{
    /**
     * يتحقق من المصادقة والصلاحية ونطاق الوحدة والفئة النوعية وسجل الكادر المرتبط بالطلب.
     */
    protected function authorizeEmployeeRequest(
        ?string $permission = null,
        bool $checkEmployeeScope = true,
        ?string $requiredStaffType = null,
        ?string $targetUnitInputKey = null
    ): bool {
        $user = AppUser::current($this);
        if (! $user) {
            return false;
        }

        if ($permission !== null && ! $user->hasPermission($permission)) {
            return false;
        }

        if ($requiredStaffType !== null && ! $user->canAccessStaffType($requiredStaffType)) {
            return false;
        }

        if ($targetUnitInputKey !== null && $this->filled($targetUnitInputKey)) {
            if (! $user->canAccessUnit((string) $this->input($targetUnitInputKey))) {
                return false;
            }
        }

        if (! $checkEmployeeScope) {
            return true;
        }

        $employeeId = (string) ($this->route('id') ?: $this->route('employeeId') ?: $this->input('employee_id', ''));
        if ($employeeId === '') {
            return false;
        }

        if (! Employee::where('employee_id', $employeeId)->exists()) {
            return true;
        }

        return Employee::visibleTo($user)->where('employee_id', $employeeId)->exists();
    }
}
