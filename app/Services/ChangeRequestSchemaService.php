<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\QualificationGrade;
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
            'employee_organizational_units' => null,
            'academic_rank_histories' => null,
            'administrative_grade_histories' => null,
            'employment_records' => $targetRecordId
                ? $employee->employmentRecords()->where('employment_record_id', $targetRecordId)->first()
                : null,
            'employee_qualifications' => $targetRecordId
                ? $employee->qualifications()->where('qualification_id', $targetRecordId)->first()
                : null,
            'employee_decisions' => $targetRecordId
                ? $employee->decisions()->where('employee_decisions.decision_id', $targetRecordId)->first()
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

            if (in_array($key, ['date_of_birth', 'first_appointment_date', 'academic_appointment_date', 'admin_appointment_date', 'first_contract_date', 'contract_start_date', 'contract_end_date', 'start_date', 'end_date', 'graduation_date', 'document_date', 'issue_date', 'effective_start_date', 'effective_end_date'], true)) {
                $fieldDef['type'] = 'date';
            } elseif (in_array($key, ['is_primary_unit', 'is_primary', 'is_confidential'], true)) {
                $fieldDef['type'] = 'checkbox';
            } elseif ($key === 'is_valid') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = [
                    ['value' => '1', 'label' => 'ساري'],
                    ['value' => '0', 'label' => 'غير ساري'],
                ];
            } elseif ($key === 'statement') {
                $fieldDef['type'] = 'textarea';
            } elseif ($key === 'weekly_hours') {
                $fieldDef['type'] = 'number';
            } elseif ($key === 'decision_type_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::decisionTypes()
                    ->map(fn ($dt) => ['value' => (string) $dt->decision_type_id, 'label' => $dt->type_name_ar])
                    ->values()->all();
            } elseif ($key === 'birth_governorate_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::governorates()
                    ->map(fn ($gov) => ['value' => (string) $gov->governorate_id, 'label' => $gov->name_ar])
                    ->values()->all();
            } elseif ($key === 'decision_id' && $cr->employee) {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = $cr->employee->decisions()
                    ->with('type')
                    ->orderByDesc('issue_date')
                    ->get()
                    ->map(fn ($d) => [
                        'value' => (string) $d->decision_id,
                        'label' => trim($d->decision_number.($d->type?->type_name_ar ? ' — '.$d->type->type_name_ar : '')),
                    ])
                    ->values()->all();
            } elseif ($key === 'qualification_id' && $cr->employee) {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = $cr->employee->qualifications()
                    ->with('level')
                    ->orderByDesc('graduation_date')
                    ->get()
                    ->map(fn ($q) => [
                        'value' => (string) $q->qualification_id,
                        'label' => trim(($q->level?->level_name_ar ? $q->level->level_name_ar.' — ' : '').($q->degree_title ?? '')),
                    ])
                    ->values()->all();
            } elseif ($key === 'contract_id' && $cr->employee_id) {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ContractorContract::where('employee_id', $cr->employee_id)
                    ->orderByDesc('contract_start_date')
                    ->get()
                    ->map(fn ($c) => [
                        'value' => (string) $c->contract_id,
                        'label' => trim(($c->contract_number ?: 'عقد').($c->contract_start_date ? ' — '.$c->contract_start_date->format('Y-m-d') : '')),
                    ])
                    ->values()->all();
            } elseif ($key === 'gender') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = [['value' => 'male', 'label' => 'ذكر'], ['value' => 'female', 'label' => 'أنثى']];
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
            } elseif ($key === 'appointing_authority_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = ReferenceCacheService::appointingAuthorities()
                    ->map(fn ($a) => ['value' => (string) $a->appointing_authority_id, 'label' => $a->name_ar])
                    ->values()->all();
            } elseif ($key === 'qualification_grade_id') {
                $fieldDef['type'] = 'select';
                $fieldDef['options'] = QualificationGrade::orderBy('qualification_grade_id')
                    ->get()
                    ->map(fn ($qg) => ['value' => (string) $qg->qualification_grade_id, 'label' => $qg->grade_name_ar])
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
