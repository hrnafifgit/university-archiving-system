<?php

namespace App\Services;

use App\Http\Requests\StoreEmployeeRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Models\QualificationLevel;
use App\Support\StaffConstants;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * خدمة إنشاء وتهيئة ملف الكادر الجديد بكافة تفرعاته (الأكاديمي، الإداري، المتعاقد، المؤهلات، والوثائق الأولية).
 */
class EmployeeOnboardingService
{
    public function __construct(private readonly ReferenceLookupService $lookups) {}

    public function createEmployeeProfile(
        StoreEmployeeRequest $request,
        array $validated,
        ?AppUser $user,
        bool $requiresAccreditation,
        Collection $rankHistoryInputs
    ): Employee {
        return DB::transaction(function () use ($validated, $request, $user, $requiresAccreditation, $rankHistoryInputs) {
            $staffType = $validated['staff_type'];
            $employee = $this->createBaseEmployeeRecord($validated, $requiresAccreditation);

            $effectiveStartDate = $validated['start_date']
                ?? $validated['academic_appointment_date']
                ?? $validated['admin_appointment_date']
                ?? $validated['contract_start_date']
                ?? now()->toDateString();

            $qualification = $this->attachInitialQualifications($employee, $validated);
            $this->attachEmployeeSubtypes($employee, $validated, $rankHistoryInputs, $effectiveStartDate);
            $this->attachInitialAssignmentAndPayroll($employee, $validated, $user, $effectiveStartDate);

            $decision = null;
            if (! empty($validated['decision_number'])) {
                $decision = EmployeeDecision::createForAssignment($employee, $validated['decision_number'], [
                    'issue_date' => $effectiveStartDate,
                    'effective_start_date' => $effectiveStartDate,
                    'is_valid' => true,
                ]);
            }

            $this->attachInitialDocuments($employee, $request, $validated, $qualification, $decision, $effectiveStartDate);

            AuditLogService::log('EMPLOYEE_CREATE', 'employees', $employee->employee_id, null, [
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'staff_type' => $staffType,
                'approval_status' => $employee->approval_status,
            ]);

            if ($requiresAccreditation && $user) {
                $this->queueInitialAccreditationIfNeeded($employee, $user, $staffType);
            }

            return $employee;
        });
    }

    private function createBaseEmployeeRecord(array $validated, bool $requiresAccreditation): Employee
    {
        $staffType = $validated['staff_type'];
        $rawEmpNumber = trim((string) ($validated['employee_number'] ?? ''));

        $empNumber = match (true) {
            $rawEmpNumber !== '' => $rawEmpNumber,
            $staffType === 'hourly' => null,
            default => 'EMP-'.now()->format('y').'-'.strtoupper(Str::random(5)),
        };

        $isActiveRecord = ! $requiresAccreditation;
        if (! $requiresAccreditation && ! empty($validated['employment_status_id'])) {
            $status = EmploymentStatus::find($validated['employment_status_id']);
            $isActiveRecord = $status ? (bool) $status->is_active_status : true;
        }

        $generalNotes = trim((string) ($validated['notes'] ?? ''));
        $isDual = $staffType === 'dual' || ! empty($validated['is_dual_role']);
        if ($isDual) {
            $generalNotes = Employee::appendDualNoteText($generalNotes) ?? '';
        }

        return Employee::create([
            'employee_number' => $empNumber,
            'national_id' => $validated['national_id'] ?? null,
            'full_name_ar' => $validated['full_name_ar'],
            'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'place_of_birth' => $validated['place_of_birth'] ?? null,
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'email' => $validated['email'] ?? null,
            'first_appointment_date' => $validated['first_appointment_date'] ?? ($validated['start_date'] ?? null),
            'initial_appointing_entity' => $validated['initial_appointing_entity'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
            'notes' => $generalNotes !== '' ? $generalNotes : null,
            'approval_status' => $requiresAccreditation ? 'pending' : ($validated['approval_status'] ?? 'approved'),
            'is_active_record' => $isActiveRecord,
        ]);
    }

    private function attachEmployeeSubtypes(
        Employee $employee,
        array $validated,
        Collection $rankHistoryInputs,
        string $effectiveStartDate
    ): void {
        $staffType = $validated['staff_type'];

        if (in_array($staffType, ['academic', 'dual'], true)) {
            AcademicStaff::create([
                'employee_id' => $employee->employee_id,
                'academic_appointment_date' => $validated['academic_appointment_date'] ?? ($validated['start_date'] ?? null),
                'is_department_head' => ! empty($validated['is_department_head']),
            ]);

            if ($rankHistoryInputs->isNotEmpty()) {
                $hasExplicitCurrentRank = $rankHistoryInputs->contains(fn ($r) => ! empty($r['is_current']));
                foreach ($rankHistoryInputs as $idx => $rItem) {
                    AcademicRankHistory::create([
                        'employee_id' => $employee->employee_id,
                        'academic_rank_id' => $rItem['academic_rank_id'],
                        'start_date' => $rItem['start_date'] ?? ($validated['academic_appointment_date'] ?? $effectiveStartDate),
                        'end_date' => $rItem['end_date'] ?? null,
                        'is_current' => $hasExplicitCurrentRank
                            ? ! empty($rItem['is_current'])
                            : ($idx === $rankHistoryInputs->count() - 1),
                    ]);
                }
            } elseif (! empty($validated['academic_rank_id'])) {
                AcademicRankHistory::create([
                    'employee_id' => $employee->employee_id,
                    'academic_rank_id' => $validated['academic_rank_id'],
                    'start_date' => $validated['academic_appointment_date'] ?? $effectiveStartDate,
                    'is_current' => true,
                ]);
            }
        } elseif ($staffType === 'administrative') {
            AdministrativeStaff::create([
                'employee_id' => $employee->employee_id,
                'admin_appointment_date' => $validated['admin_appointment_date'] ?? ($validated['start_date'] ?? null),
                'contract_type' => $validated['contract_type'] ?? null,
            ]);

            $gradeHistoryInputs = collect($validated['grade_histories'] ?? [])
                ->filter(fn ($g) => is_array($g) && ! empty($g['job_grade_id']))
                ->values();

            if ($gradeHistoryInputs->isNotEmpty()) {
                $hasExplicitCurrentGrade = $gradeHistoryInputs->contains(fn ($g) => ! empty($g['is_current']));
                foreach ($gradeHistoryInputs as $idx => $gItem) {
                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $gItem['job_grade_id'],
                        'start_date' => $gItem['start_date'] ?? ($validated['admin_appointment_date'] ?? $effectiveStartDate),
                        'end_date' => $gItem['end_date'] ?? null,
                        'is_current' => $hasExplicitCurrentGrade
                            ? ! empty($gItem['is_current'])
                            : ($idx === $gradeHistoryInputs->count() - 1),
                    ]);
                }
            } elseif (! empty($validated['job_grade_id'])) {
                AdministrativeGradeHistory::create([
                    'employee_id' => $employee->employee_id,
                    'job_grade_id' => $validated['job_grade_id'],
                    'start_date' => $validated['admin_appointment_date'] ?? $effectiveStartDate,
                    'is_current' => true,
                ]);
            }
        } elseif ($staffType === 'hourly') {
            $hasContractInput = ! empty($validated['contract_start_date'])
                || ! empty($validated['contract_end_date'])
                || ! empty($validated['weekly_hours'])
                || ! empty($validated['contract_number'])
                || isset($validated['approved_wage']);

            $contractStart = $hasContractInput
                ? ($validated['contract_start_date'] ?? $effectiveStartDate)
                : null;

            $hourly = HourlyContractor::create([
                'employee_id' => $employee->employee_id,
                'first_contract_date' => $validated['first_contract_date'] ?? $contractStart,
                'job_classification' => StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null),
                'contract_start_date' => $contractStart,
                'contract_end_date' => $validated['contract_end_date'] ?? null,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]);

            if ($hasContractInput && $contractStart) {
                $hourly->syncPrimaryContract([
                    'contract_number' => ! empty($validated['contract_number'])
                        ? $validated['contract_number']
                        : ContractorContract::nextContractNumberForDate($contractStart),
                    'wage_system' => $validated['wage_system'] ?? 'hourly',
                    'approved_wage' => $validated['approved_wage'] ?? null,
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $validated['contract_end_date'] ?? null,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                    'notes' => $validated['contract_notes'] ?? null,
                ]);
            }
        }
    }

    private function attachInitialAssignmentAndPayroll(
        Employee $employee,
        array $validated,
        ?AppUser $user,
        string $effectiveStartDate
    ): void {
        $targetUnitId = $validated['organizational_unit_id'] ?? null;
        if (! $targetUnitId && $user && ! $user->isSuperAdmin() && ! $user->isUniversityScoped() && $user->scope_unit_id) {
            $targetUnitId = $user->scope_unit_id;
        }
        if ($targetUnitId) {
            EmployeeUnitAssignment::create([
                'employee_id' => $employee->employee_id,
                'organizational_unit_id' => $targetUnitId,
                'start_date' => $validated['unit_start_date'] ?? $effectiveStartDate,
                'is_primary_unit' => true,
            ]);
        }

        if (
            ! empty($validated['employment_status_id'])
            || ! empty($validated['job_position_id'])
            || ! empty($validated['job_title_id'])
        ) {
            EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $validated['employment_status_id'] ?? null,
                'job_position_id' => $validated['job_position_id'] ?? null,
                'job_title_id' => $validated['job_title_id'] ?? null,
                'start_date' => $validated['start_date'] ?? $effectiveStartDate,
                'is_primary' => true,
                'notes' => 'التعيين الأساسي الأولي عند فتح الملف',
            ]);

            $employee->syncDerivedActiveFlag();
        }

        if (
            $employee->staff_type !== 'hourly'
            && (
                ! empty($validated['payroll_status_id'])
                || ! empty($validated['payroll_month'])
                || ! empty($validated['payroll_job_title_id'])
                || ! empty($validated['payroll_job_grade_id'])
            )
        ) {
            PayrollRecord::create([
                'employee_id' => $employee->employee_id,
                'payroll_month' => ! empty($validated['payroll_month']) ? trim($validated['payroll_month']) : now()->format('Y-m'),
                'payroll_status_id' => $validated['payroll_status_id'] ?? null,
                'job_title_id' => $validated['payroll_job_title_id'] ?? ($validated['job_title_id'] ?? null),
                'job_grade_id' => $validated['payroll_job_grade_id'] ?? ($validated['job_grade_id'] ?? null),
                'notes' => $validated['payroll_notes'] ?? 'كشف الراتب الأولي عند فتح الملف',
            ]);
        }
    }

    private function attachInitialQualifications(Employee $employee, array $validated): ?EmployeeQualification
    {
        $qualification = null;
        $levelOrders = QualificationLevel::pluck('level_order', 'qualification_level_id');
        $qualInputs = collect($validated['qualifications'] ?? [])
            ->filter(fn ($q) => is_array($q) && ! empty($q['qualification_level_id']))
            ->sortBy(fn ($q) => (int) ($levelOrders[$q['qualification_level_id']] ?? 0))
            ->values();

        if ($qualInputs->isNotEmpty()) {
            $hasExplicitHighest = $qualInputs->contains(fn ($q) => ! empty($q['is_highest_qualification']));
            foreach ($qualInputs as $idx => $qItem) {
                [$univId, $countryId] = $this->lookups->resolveUniversity(
                    $qItem['university_id'] ?? null,
                    null,
                    $qItem['country_id'] ?? null
                );

                $isHighest = $hasExplicitHighest
                    ? ! empty($qItem['is_highest_qualification'])
                    : ($idx === $qualInputs->count() - 1);

                $createdQual = EmployeeQualification::create([
                    'employee_id' => $employee->employee_id,
                    'qualification_level_id' => $qItem['qualification_level_id'],
                    'specialization_id' => $qItem['specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                    'university_id' => $univId,
                    'country_id' => $countryId,
                    'degree_title' => $qItem['degree_title'] ?? 'مؤهل علمي',
                    'grade_or_gpa' => $qItem['grade_or_gpa'] ?? null,
                    'study_mode' => $qItem['study_mode'] ?? null,
                    'graduation_date' => $qItem['graduation_date'] ?? null,
                    'award_date' => $qItem['award_date'] ?? null,
                    'is_highest_qualification' => $isHighest,
                    'verification_status' => $qItem['verification_status'] ?? 'verified',
                ]);
                $qualification = $isHighest ? $createdQual : ($qualification ?? $createdQual);
            }

            return $qualification;
        }

        if (! empty($validated['qualification_level_id'])) {
            [$univId, $countryId] = $this->lookups->resolveUniversity(
                $validated['university_id'] ?? null,
                $validated['university_name'] ?? null,
                $validated['country_id'] ?? null
            );

            $gradDate = $validated['graduation_date'] ?? null;
            if (! $gradDate && ! empty($validated['graduation_year'])) {
                $gradDate = $validated['graduation_year'].'-06-01';
            }

            return EmployeeQualification::create([
                'employee_id' => $employee->employee_id,
                'qualification_level_id' => $validated['qualification_level_id'],
                'specialization_id' => $validated['qual_specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                'university_id' => $univId,
                'country_id' => $countryId,
                'degree_title' => $validated['degree_title'] ?? ($validated['qual_title'] ?? 'مؤهل علمي'),
                'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
                'study_mode' => $validated['study_mode'] ?? null,
                'graduation_date' => $gradDate,
                'award_date' => $validated['award_date'] ?? null,
                'is_highest_qualification' => true,
                'verification_status' => $validated['verification_status'] ?? 'verified',
            ]);
        }

        return null;
    }

    private function attachInitialDocuments(
        Employee $employee,
        StoreEmployeeRequest $request,
        array $validated,
        ?EmployeeQualification $qualification,
        ?EmployeeDecision $decision,
        string $effectiveStartDate
    ): void {
        if ($request->hasFile('photo_file')) {
            DocumentStorageService::storeEmployeePhoto($employee, $request->file('photo_file'));
        }

        if ($request->hasFile('document_file')) {
            DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), [
                'document_type_id' => $validated['document_type_id'] ?? null,
                'qualification_id' => $qualification?->qualification_id,
                'decision_id' => $decision?->decision_id,
                'document_title' => $validated['document_title'] ?? 'مسوغ التعيين الأولي',
                'auto_link_number' => $validated['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                'document_date' => $effectiveStartDate,
                'is_confidential' => false,
            ]);
        }

        foreach ($validated['documents'] ?? [] as $idx => $docItem) {
            $docFile = $request->file("documents.{$idx}.document_file");
            if (! $docFile) {
                continue;
            }
            DocumentStorageService::storeEmployeeDocument($employee, $docFile, [
                'document_type_id' => $docItem['document_type_id'] ?? null,
                'qualification_id' => $qualification?->qualification_id,
                'decision_id' => $decision?->decision_id,
                'document_title' => $docItem['document_title'] ?? ('وثيقة مرفقة #'.($idx + 1)),
                'auto_link_number' => $docItem['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                'document_date' => $effectiveStartDate,
                'is_confidential' => false,
            ]);
        }
    }

    private function queueInitialAccreditationIfNeeded(Employee $employee, AppUser $user, string $staffType): void
    {
        $authority = WorkflowService::deriveCompetentAuthority($employee, 'personal_data', 'employees');

        WorkflowService::submitChangeRequest(
            $user,
            $employee,
            'personal_data',
            ['approval_status' => 'approved'],
            'employees',
            $employee->employee_id,
            ['approval_status' => 'pending'],
            'طلب اعتماد إدراج كادر جديد وارد من المستخدم المخول',
            'accreditation',
            $authority,
            $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
        );
    }
}
