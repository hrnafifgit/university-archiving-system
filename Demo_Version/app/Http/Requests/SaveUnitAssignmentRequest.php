<?php

namespace App\Http\Requests;

use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class SaveUnitAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = AppUser::current($this);
        if (! $user) {
            return false;
        }

        $employeeId = (string) $this->route('id');
        if ($employeeId !== '' && Employee::where('employee_id', $employeeId)->exists()) {
            return Employee::visibleTo($user)->where('employee_id', $employeeId)->exists();
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'organizational_unit_id' => 'required|exists:organizational_units,organizational_unit_id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'is_primary_unit' => 'nullable|boolean',
        ];
    }
}
