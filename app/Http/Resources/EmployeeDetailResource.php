<?php

namespace App\Http\Resources;

use App\Models\AppUser;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * موارد الكادر — نسخة تفصيلية كاملة (360°) متوافقة مع مخطط ERD-MAIN
 */
class EmployeeDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = AppUser::current($request);
        $canViewConfidential = $user && (
            $user->canViewConfidentialDocuments()
            || ($user->employee_id && (string) $user->employee_id === (string) $this->employee_id)
        );

        $staffTypes = [];
        $subtypesData = [];

        if ($this->academicStaff) {
            $staffTypes[] = 'academic';
            $subtypesData['academic'] = [
                'academic_appointment_date' => $this->academicStaff->academic_appointment_date?->toDateString(),
                'is_department_head' => (bool) $this->academicStaff->is_department_head,
                'rank_histories' => $this->academicStaff->rankHistories->map(fn ($rh) => [
                    'rank_history_id' => $rh->rank_history_id,
                    'academic_rank_id' => $rh->academic_rank_id,
                    'rank_name' => $rh->academicRank?->rank_name_ar,
                    'start_date' => $rh->start_date?->toDateString(),
                    'end_date' => $rh->end_date?->toDateString(),
                    'is_current' => (bool) $rh->is_current,
                ])->values(),
            ];
        }

        if ($this->administrativeStaff) {
            $staffTypes[] = 'administrative';
            $gradeHistories = $this->administrativeStaff->relationLoaded('gradeHistories')
                ? $this->administrativeStaff->gradeHistories
                : collect();
            $subtypesData['administrative'] = [
                'admin_appointment_date' => $this->administrativeStaff->admin_appointment_date?->toDateString(),
                'contract_type' => $this->administrativeStaff->contract_type,
                'grade_histories' => $gradeHistories->map(fn ($gh) => [
                    'admin_grade_history_id' => $gh->admin_grade_history_id,
                    'job_grade_id' => $gh->job_grade_id,
                    'grade_name' => $gh->jobGrade?->grade_name_ar,
                    'start_date' => $gh->start_date?->toDateString(),
                    'end_date' => $gh->end_date?->toDateString(),
                    'is_current' => (bool) $gh->is_current,
                ])->values(),
            ];
        }

        if ($this->hourlyContractor) {
            $staffTypes[] = 'hourly';
            $contracts = $this->hourlyContractor->contracts ?? collect();
            $latestContract = $contracts->first();
            $subtypesData['hourly'] = [
                'first_contract_date' => $this->hourlyContractor->first_contract_date?->toDateString(),
                'job_classification' => $this->hourlyContractor->job_classification,
                'contract_start_date' => $latestContract?->contract_start_date?->toDateString()
                    ?? $this->hourlyContractor->contract_start_date?->toDateString(),
                'contract_end_date' => $latestContract?->contract_end_date?->toDateString()
                    ?? $this->hourlyContractor->contract_end_date?->toDateString(),
                'weekly_hours' => $latestContract?->weekly_hours ?? $this->hourlyContractor->weekly_hours,
                'contracts' => $contracts->map(fn ($c) => [
                    'contract_id' => $c->contract_id,
                    'contract_number' => $c->contract_number,
                    'wage_system' => $c->wage_system,
                    'approved_wage' => $c->approved_wage !== null ? (float) $c->approved_wage : null,
                    'weekly_hours' => $c->weekly_hours,
                    'contract_start_date' => $c->contract_start_date?->toDateString(),
                    'contract_end_date' => $c->contract_end_date?->toDateString(),
                    'contract_status' => $c->contract_status,
                    'notes' => $c->notes,
                    'documents_count' => $c->relationLoaded('documents') ? $c->documents->count() : null,
                ])->values(),
            ];
        }

        $visibleDocs = $this->documents->filter(fn ($doc) => ! $doc->is_confidential || $canViewConfidential)->values();

        return [
            'employee_id' => $this->employee_id,
            'employee_number' => $this->employee_number,
            'national_id' => $this->national_id,
            'full_name_ar' => $this->full_name_ar,
            'gender' => $this->gender,
            'gender_label' => StaffConstants::genderLabel($this->gender),
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'place_of_birth' => $this->place_of_birth,
            'phone_number' => $this->phone_number,
            'first_appointment_date' => $this->first_appointment_date?->toDateString(),
            'initial_appointing_entity' => $this->initial_appointing_entity,
            'notes' => $this->notes,
            'approval_status' => $this->approval_status ?? 'approved',
            'is_active_record' => (bool) $this->is_active_record,
            'specialization' => $this->exactSpecialization ? [
                'specialization_id' => $this->exactSpecialization->specialization_id,
                'specialization_name' => $this->exactSpecialization->specialization_name_ar,
            ] : null,
            'appointment_qualification' => $this->appointmentQualLevel ? [
                'level_id' => $this->appointmentQualLevel->qualification_level_id,
                'level_name' => $this->appointmentQualLevel->level_name_ar,
            ] : null,
            'staff_type' => $this->staff_type_label,
            'staff_types' => $staffTypes,
            'subtypes' => $subtypesData,
            'unit_assignments' => $this->unitAssignments->map(fn ($ua) => [
                'unit_assignment_id' => $ua->unit_assignment_id,
                'organizational_unit_id' => $ua->organizational_unit_id,
                'unit_name' => $ua->organizationalUnit?->unit_name_ar,
                'unit_type_id' => $ua->organizationalUnit?->unit_type_id,
                'unit_type' => $ua->organizationalUnit?->unit_type,
                'unit_type_name' => $ua->organizationalUnit?->unit_type_name,
                'is_primary_unit' => (bool) $ua->is_primary_unit,
                'start_date' => $ua->start_date?->toDateString(),
                'end_date' => $ua->end_date?->toDateString(),
            ])->values(),
            'employment_records' => $this->employmentRecords->map(fn ($er) => [
                'employment_record_id' => $er->employment_record_id,
                'employment_status' => $er->employmentStatus?->status_name_ar,
                'job_position' => $er->jobPosition?->position_name_ar,
                'job_title' => $er->jobTitle?->title_name_ar,
                'job_grade' => $er->is_primary ? $this->current_job_grade?->grade_name_ar : null,
                'start_date' => $er->start_date?->toDateString(),
                'end_date' => $er->end_date?->toDateString(),
                'is_primary' => (bool) $er->is_primary,
                'notes' => $er->notes,
            ])->values(),
            'payroll_records' => $this->payrollRecords->map(fn ($pr) => [
                'payroll_id' => $pr->payroll_id,
                'payroll_month' => $pr->payroll_month,
                'payroll_status' => $pr->payrollStatus?->status_name_ar,
                'job_title' => $pr->jobTitle?->title_name_ar,
                'job_grade' => $pr->jobGrade?->grade_name_ar,
                'notes' => $pr->notes,
            ])->values(),
            'qualifications' => $this->qualifications->map(fn ($q) => [
                'qualification_id' => $q->qualification_id,
                'qualification_level' => $q->level?->level_name_ar,
                'specialization' => $q->specialization?->specialization_name_ar,
                'university' => $q->university?->university_name_ar,
                'country' => $q->country?->country_name_ar,
                'degree_title' => $q->degree_title,
                'grade_or_gpa' => $q->grade_or_gpa,
                'graduation_date' => $q->graduation_date?->toDateString(),
                'award_date' => $q->award_date?->toDateString(),
                'is_highest_qualification' => (bool) $q->is_highest_qualification,
                'verification_status' => $q->verification_status,
            ])->values(),
            'documents' => $visibleDocs->map(function ($doc) {
                $curr = $doc->versions->firstWhere('is_current', true) ?? $doc->versions->first();

                return [
                    'document_id' => $doc->document_id,
                    'document_title' => $doc->document_title,
                    'document_type' => $doc->documentType?->type_name_ar,
                    'is_confidential' => (bool) $doc->is_confidential,
                    'current_version' => $curr?->version_number,
                    'versions_count' => $doc->versions->count(),
                    '_links' => [
                        'versions' => url("/api/v1/documents/{$doc->document_id}/versions"),
                    ],
                ];
            })->values(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            '_links' => [
                'self' => url("/api/v1/employees/{$this->employee_id}"),
                'documents' => url("/api/v1/employees/{$this->employee_id}/documents"),
                'contracts' => url("/api/v1/employees/{$this->employee_id}/contracts"),
                'collection' => url('/api/v1/employees'),
            ],
        ];
    }
}
