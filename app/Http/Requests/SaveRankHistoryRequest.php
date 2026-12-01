<?php

namespace App\Http\Requests;

use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class SaveRankHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employeeId = (string) $this->route('id');
        $user = AppUser::current($this);
        if (! $user) {
            return false;
        }

        if (! $user->canAccessStaffType('academic')) {
            return false;
        }

        if ($employeeId !== '' && Employee::where('employee_id', $employeeId)->exists()) {
            return Employee::visibleTo($user)->where('employee_id', $employeeId)->exists();
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'academic_rank_id' => 'required|exists:academic_ranks,academic_rank_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_current' => 'nullable|boolean',
        ];
    }
}
