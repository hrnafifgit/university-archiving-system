<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Support\StaffConstants;
use Carbon\CarbonInterface;

class ChangeRequestSchemaService
{
    /**
     * التقاط لقطة القيم الحالية من قاعدة البيانات للمقارنة التلقائية قبل/بعد.
     *
     * @param  array<int, string>  $fields
     * @return array<string, mixed>|null
     */
    public function resolveCurrentRecordSnapshot(Employee $employee, ?string $targetTable, ?string $targetRecordId, array $fields): ?array
    {
        $fields = array_values(array_diff($fields, ['_staged_file']));
        if (empty($fields) || empty($targetTable)) {
            return null;
        }

        $record = match ($targetTable) {
            'employees' => $employee,
            'academic_staff' => $employee->academicStaff,
            'administrative_staff' => $employee->administrativeStaff,
            'hourly_contractors' => $employee->hourlyContractor,
            'contractor_contracts' => $targetRecordId
                ? ContractorContract::where('employee_id', $employee->employee_id)->where('contract_id', $targetRecordId)->first()
                : null,
            'employee_organizational_units' => $targetRecordId
                ? $employee->unitAssignments()->where('unit_assignment_id', $targetRecordId)->first()
                : null,
            'academic_rank_histories' => $targetRecordId
                ? $employee->academicStaff?->rankHistories()->where('rank_history_id', $targetRecordId)->first()
                : null,
            'administrative_grade_histories' => $targetRecordId
                ? $employee->administrativeStaff?->gradeHistories()->where('admin_grade_history_id', $targetRecordId)->first()
                : null,
            'employment_records' => $targetRecordId
                ? $employee->employmentRecords()->where('employment_record_id', $targetRecordId)->first()
                : null,
            'payroll_records' => $targetRecordId
                ? $employee->payrollRecords()->where('payroll_id', $targetRecordId)->first()
                : null,
            'employee_qualifications' => $targetRecordId
                ? $employee->qualifications()->where('qualification_id', $targetRecordId)->first()
                : null,
            'documents' => $targetRecordId
                ? $employee->documents()->where('document_id', $targetRecordId)->first()
                : null,
            default => null,
        };

        if (! $record) {
            return null;
        }

        $snapshot = [];
        foreach ($fields as $field) {
            $value = $record->{$field} ?? null;
            if ($value instanceof CarbonInterface) {
                $value = $value->toDateString();
            }
            $snapshot[$field] = $value;
        }

        return $snapshot;
    }

    /**
     * بناء مخطط حقول عربية حقيقية لنافذة تعديل وإعادة إرسال الطلب حسب الجدول المستهدف.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildResubmitFieldSchema(ChangeRequest $cr, AppUser $user): array
    {
        $table = trim((string) ($cr->target_table ?? ''));
        $allowedKeys = StaffConstants::WORKFLOW_ALLOWED_FIELDS[$table] ?? array_keys((array) ($cr->requested_values ?? []));
        $allowedKeys = array_values(array_filter($allowedKeys, static fn ($key): bool => $key !== '_staged_file'));

        if ($table === 'employees' && ! $user->isSuperAdmin()) {
            $allowedKeys = array_values(array_diff($allowedKeys, ['approval_status']));
        }
        if ($table === 'documents' && ! $user->canViewConfidentialDocuments()) {
            $allowedKeys = array_values(array_diff($allowedKeys, ['is_confidential']));
        }

        $schema = [];
        foreach ($allowedKeys as $key) {
            $fieldDef = [
                'name' => $key,
                'label' => StaffConstants::fieldLabel($key),
                'type' => 'text',
                'options' => null,
            ];

            if (in_array($key, ['date_of_birth', 'first_appointment_date', 'academic_appointment_date', 'admin_appointment_date', 'first_contract_date', 'contract_start_date', 'contract_end_date', 'start_date', 'end_date', 'graduation_date', 'award_date', 'document_date'], true)) {
                $fieldDef['type'] = 'date';
            } elseif (in_array($key, ['is_department_head', 'is_primary_unit', 'is_current', 'is_primary', 'is_highest_qualification', 'is_confidential'], true)) {
                $fieldDef['type'] = 'checkbox';
            } elseif (in_array($key, ['approved_wage', 'weekly_hours'], true)) {
                $fieldDef['type'] = 'number';
            } elseif ($key === 'notes') {
                $fieldDef['type'] = 'textarea';
            } elseif ($key === 'gender') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = [['value' => 'male', 'label' => 'ذكر'], ['value' => 'female', 'label' => 'أنثى']];
            } elseif ($key === 'wage_system') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = [['value' => 'hourly', 'label' => 'بالساعة'], ['value' => 'monthly', 'label' => 'شهري']];
            } elseif ($key === 'study_mode') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = [['value' => 'internal', 'label' => 'داخلي'], ['value' => 'external', 'label' => 'خارجي / ابتعاث']];
            } elseif ($key === 'job_classification') {
                $fieldDef['type'] = 'select';
                $opts = [];
                if ($user->canAccessStaffType('academic')) {
                    $opts[] = ['value' => 'academic', 'label' => 'متعاقد أكاديمي'];
                }
                if ($user->canAccessStaffType('administrative')) {
                    $opts[] = ['value' => 'administrative', 'label' => 'متعاقد إداري'];
                }
                $fieldDef['options'] = $opts;
            } elseif ($key === 'organizational_unit_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = array_map(
                    fn ($o) => ['value' => $o['id'], 'label' => $o['full_path']],
                    OrganizationalUnit::buildHierarchyOptions($user->accessibleUnitIds(), true)
                );
            } elseif ($key === 'academic_rank_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::academicRanks()
                    ->map(fn ($r) => ['value' => $r->academic_rank_id, 'label' => $r->rank_name_ar])
                    ->values()->all();
            } elseif ($key === 'job_grade_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::jobGrades()
                    ->map(fn ($g) => ['value' => $g->job_grade_id, 'label' => $g->grade_name_ar])
                    ->values()->all();
            } elseif ($key === 'job_position_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::jobPositions()
                    ->map(fn ($p) => ['value' => (string) $p->job_position_id, 'label' => $p->position_name_ar])
                    ->values()->all();
            } elseif ($key === 'employment_status_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::employmentStatuses()
                    ->map(fn ($s) => ['value' => (string) $s->employment_status_id, 'label' => $s->status_name_ar])
                    ->values()->all();
            } elseif ($key === 'job_title_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::jobTitles()
                    ->map(fn ($t) => ['value' => $t->job_title_id, 'label' => $t->title_name_ar])
                    ->values()->all();
            } elseif ($key === 'payroll_status_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::payrollStatuses()
                    ->map(fn ($p) => ['value' => (string) $p->payroll_status_id, 'label' => $p->status_name_ar])
                    ->values()->all();
            } elseif (in_array($key, ['exact_specialization_id', 'specialization_id'], true)) {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::specializations()
                    ->map(fn ($s) => ['value' => $s->specialization_id, 'label' => $s->specialization_name_ar])
                    ->values()->all();
            } elseif (in_array($key, ['appointment_qual_level_id', 'qualification_level_id'], true)) {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::qualificationLevels()
                    ->map(fn ($l) => ['value' => (string) $l->qualification_level_id, 'label' => $l->level_name_ar])
                    ->values()->all();
            } elseif ($key === 'university_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::universities()
                    ->map(fn ($u) => ['value' => $u->university_id, 'label' => $u->university_name_ar])
                    ->values()->all();
            } elseif ($key === 'country_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::countries()
                    ->map(fn ($c) => ['value' => (string) $c->country_id, 'label' => $c->country_name_ar])
                    ->values()->all();
            } elseif ($key === 'document_type_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::documentTypes()
                    ->map(fn ($d) => ['value' => (string) $d->document_type_id, 'label' => $d->type_name_ar])
                    ->values()->all();
            }

            $schema[] = $fieldDef;
        }

        return $schema;
    }
}
