<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesEmployeeScopeRequest;
use App\Models\AppUser;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use App\Support\StaffConstants;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreChangeRequestRequest extends FormRequest
{
    use AuthorizesEmployeeScopeRequest;

    public function authorize(): bool
    {
        $user = AppUser::current($this);
        if (! $user || ! $user->is_active) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $targetTable = $this->input('target_table');
        $category = $this->input('change_category');
        $targetTableStr = is_string($targetTable) ? $targetTable : null;
        $categoryStr = is_string($category) ? $category : null;

        if ($this->filled('employee_id') && Str::isUuid((string) $this->input('employee_id'))) {
            $employee = Employee::find((string) $this->input('employee_id'));
            if ($employee) {
                return $user->canSubmitChangeRequestFor($employee, $targetTableStr, $categoryStr);
            }
        }

        if ($user->canRequestOwnProfileUpdate()) {
            return true;
        }

        if ($targetTableStr === 'documents' || $categoryStr === 'document_upload') {
            return $user->hasPermission('archive.create|archive.update');
        }

        if ($targetTableStr === 'employee_decisions') {
            return $user->hasPermission('decisions.create|decisions.update');
        }

        return $user->hasPermission('employees.create|employees.update');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('requested_values'))) {
            $decoded = json_decode($this->input('requested_values'), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                unset($decoded['_staged_file']);
                $merge['requested_values'] = $decoded;
            }
        } elseif (is_array($this->input('requested_values'))) {
            $rv = $this->input('requested_values');
            unset($rv['_staged_file']);
            $merge['requested_values'] = $rv;
        } elseif ($this->filled('proposed_changes_raw')) {
            $raw = trim((string) $this->input('proposed_changes_raw'));
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                unset($decoded['_staged_file']);
                $merge['requested_values'] = $decoded;
            } else {
                $merge['requested_values'] = $raw;
            }
        }

        if (! $this->filled('change_category') && $this->filled('target_table')) {
            $categoryMap = [
                'employees' => 'personal_data',
                'academic_staff' => 'academic_data',
                'administrative_staff' => 'admin_data',
                'hourly_contractors' => 'hourly_data',
                'contractor_contracts' => 'hourly_data',
                'employee_organizational_units' => 'unit_data',
                'academic_rank_histories' => 'rank_data',
                'administrative_grade_histories' => 'admin_data',
                'employment_records' => 'employment_data',
                'employee_qualifications' => 'qualification',
                'documents' => 'document_upload',
            ];
            $merge['change_category'] = $categoryMap[$this->input('target_table')] ?? 'personal_data';
        }

        if (! $this->filled('notes') && $this->filled('reason')) {
            $merge['notes'] = $this->input('reason');
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $categories = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_CATEGORIES));
        $tables = implode(',', array_keys(StaffConstants::WORKFLOW_ALLOWED_FIELDS));
        $types = implode(',', array_keys(StaffConstants::CHANGE_REQUEST_TYPES));
        $channels = implode(',', array_keys(StaffConstants::REQUEST_CHANNELS));

        $user = AppUser::current($this);
        $authorityKeys = array_keys(StaffConstants::COMPETENT_AUTHORITIES);
        if (! $user || ! $user->isSuperAdmin()) {
            $authorityKeys = array_values(array_filter(
                $authorityKeys,
                static fn (string $key): bool => $key !== 'system_admin'
            ));
        }

        return [
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'request_type' => 'nullable|string|in:'.$types,
            'change_category' => 'required|string|in:'.$categories,
            'competent_authority' => ['nullable', 'string', Rule::in($authorityKeys)],
            'request_channel' => 'nullable|string|in:'.$channels,
            'target_table' => 'nullable|string|in:'.$tables,
            'target_record_id' => 'nullable|uuid',
            'requested_values' => 'required|array|min:1',
            'notes' => 'nullable|string|max:1000',
            'document_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'competent_authority.in' => 'الجهة المختصة المحددة غير مصرح بها لغير مدير النظام.',
        ];
    }
}
