<?php

namespace App\Services;

use App\Http\Requests\StoreEmployeeRequest;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Models\QualificationLevel;
use App\Support\StaffConstants;
use Carbon\Carbon;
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
        return DB::transaction(function () use ($validated, $request, $user, $rankHistoryInputs) {
            $staffType = $validated['staff_type'];
            $employee = $this->createBaseEmployeeRecord($validated);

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
            ]);

            return $employee;
        });
    }

    /**
     * الإنشاء المؤجل لغير مدير النظام: لا يُدرج أي صف في employees، بل تُخزَّن البيانات والوثائق المؤقتة داخل ChangeRequest
     */
    public function submitDeferredEmployeeRequest(
        StoreEmployeeRequest $request,
        array $validated,
        AppUser $user,
        Collection $rankHistoryInputs
    ): ChangeRequest {
        $payload = $validated;
        unset($payload['photo_file'], $payload['document_file'], $payload['documents']);

        if ($rankHistoryInputs->isNotEmpty()) {
            $payload['_rank_histories'] = $rankHistoryInputs->values()->all();
        }

        if ($request->hasFile('photo_file')) {
            $payload['_staged_photo'] = DocumentStorageService::stagePendingWorkflowDocument(
                null,
                $request->file('photo_file'),
                ['jpg', 'jpeg', 'png'],
                'photo_file'
            );
        }

        if ($request->hasFile('document_file')) {
            $payload['_staged_file'] = DocumentStorageService::stagePendingWorkflowDocument(
                null,
                $request->file('document_file')
            );
        }

        $stagedDocs = [];
        foreach ($validated['documents'] ?? [] as $idx => $docItem) {
            $docFile = $request->file("documents.{$idx}.document_file");
            if (! $docFile) {
                continue;
            }
            $stagedDocs[] = [
                'document_type_id' => $docItem['document_type_id'] ?? null,
                'document_title' => $docItem['document_title'] ?? ('وثيقة مرفقة #'.($idx + 1)),
                'auto_link_number' => $docItem['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                'staged_meta' => DocumentStorageService::stagePendingWorkflowDocument(null, $docFile),
            ];
        }
        if ($stagedDocs !== []) {
            $payload['_staged_documents'] = $stagedDocs;
        }

        return WorkflowService::submitChangeRequest(
            $user,
            null,
            'personal_data',
            $payload,
            'employees',
            null,
            null,
            'طلب اعتماد إدراج كادر جديد وارد من المستخدم المخول',
            'accreditation',
            null,
            $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
        );
    }

    /**
     * تجسيد طلب إنشاء الموظف المؤجل داخل جدول employees وتوابعه عند الاعتماد النهائي فقط.
     */
    public function materializeApprovedEmployeeRequest(ChangeRequest $changeRequest): Employee
    {
        $validated = is_array($changeRequest->requested_values) ? $changeRequest->requested_values : [];
        foreach (['national_id', 'phone_number'] as $piiKey) {
            if (isset($validated[$piiKey]) && is_string($validated[$piiKey]) && $validated[$piiKey] !== '') {
                try {
                    $decrypted = EncryptionAtRestService::decryptString($validated[$piiKey], 'pii');
                    if ($decrypted !== null) {
                        $validated[$piiKey] = $decrypted;
                    }
                } catch (\Throwable) {
                    // keep value if plaintext
                }
            }
        }

        $rankHistoryInputs = collect($validated['_rank_histories'] ?? [])
            ->filter(fn ($r) => is_array($r) && ! empty($r['academic_rank_id']))
            ->values();

        return DB::transaction(function () use ($validated, $changeRequest, $rankHistoryInputs) {
            $staffType = (string) ($validated['staff_type'] ?? 'administrative');
            $employee = $this->createBaseEmployeeRecord($validated);

            $effectiveStartDate = $validated['start_date']
                ?? $validated['academic_appointment_date']
                ?? $validated['admin_appointment_date']
                ?? $validated['contract_start_date']
                ?? now()->toDateString();

            $qualification = $this->attachInitialQualifications($employee, $validated);
            $this->attachEmployeeSubtypes($employee, $validated, $rankHistoryInputs, $effectiveStartDate);
            $this->attachInitialAssignmentAndPayroll($employee, $validated, $changeRequest->requestedBy, $effectiveStartDate);

            $decision = null;
            if (! empty($validated['decision_number'])) {
                $decision = EmployeeDecision::createForAssignment($employee, (string) $validated['decision_number'], [
                    'issue_date' => $effectiveStartDate,
                    'effective_start_date' => $effectiveStartDate,
                    'is_valid' => true,
                ]);
            }

            if (! empty($validated['_staged_photo']) && is_array($validated['_staged_photo'])) {
                DocumentStorageService::promoteStagedPhoto($employee, $validated['_staged_photo']);
            }

            $decisionDocAttached = false;
            if (! empty($validated['_staged_file']) && is_array($validated['_staged_file'])) {
                DocumentStorageService::promoteStagedDocument($employee, $validated['_staged_file'], [
                    'document_type_id' => $validated['document_type_id'] ?? null,
                    'qualification_id' => $decision ? null : $qualification?->qualification_id,
                    'decision_id' => $decision?->decision_id,
                    'document_title' => $validated['document_title'] ?? 'مسوغ التعيين الأولي',
                    'auto_link_number' => $validated['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                    'document_date' => $effectiveStartDate,
                    'is_confidential' => false,
                ]);
                $decisionDocAttached = $decision !== null;
            }

            foreach ($validated['_staged_documents'] ?? [] as $sDoc) {
                $stagedMeta = $sDoc['staged_meta'] ?? null;
                if (! is_array($stagedMeta)) {
                    continue;
                }
                $linkDecision = $decision && ! $decisionDocAttached;
                DocumentStorageService::promoteStagedDocument($employee, $stagedMeta, [
                    'document_type_id' => $sDoc['document_type_id'] ?? null,
                    'qualification_id' => $linkDecision ? null : $qualification?->qualification_id,
                    'decision_id' => $linkDecision ? $decision->decision_id : null,
                    'document_title' => $sDoc['document_title'] ?? 'وثيقة مرفقة',
                    'auto_link_number' => $sDoc['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                    'document_date' => $effectiveStartDate,
                    'is_confidential' => false,
                ]);
                if ($linkDecision) {
                    $decisionDocAttached = true;
                }
            }

            if (! empty($validated['_activate_user_id'])) {
                AppUser::where('user_id', $validated['_activate_user_id'])
                    ->update([
                        'employee_id' => $employee->employee_id,
                        'is_active' => true,
                    ]);
            }

            AppUser::where('employee_id', $employee->employee_id)
                ->where('is_active', false)
                ->get()
                ->each(fn (AppUser $u) => $u->update(['is_active' => true]));

            AuditLogService::log('EMPLOYEE_CREATE', 'employees', $employee->employee_id, null, [
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'staff_type' => $staffType,
                'via_change_request_id' => $changeRequest->request_id,
            ]);

            return $employee;
        });
    }

    private function createBaseEmployeeRecord(array $validated): Employee
    {
        $staffType = $validated['staff_type'];
        $rawEmpNumber = trim((string) ($validated['employee_number'] ?? ''));

        $empNumber = match (true) {
            $rawEmpNumber !== '' => $rawEmpNumber,
            $staffType === 'hourly' => null,
            default => 'EMP-'.now()->format('y').'-'.strtoupper(Str::random(5)),
        };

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
            'appointing_authority_id' => $validated['appointing_authority_id'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
            'notes' => $generalNotes !== '' ? $generalNotes : null,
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
                || ! empty($validated['contract_number']);

            $contractStart = $hasContractInput
                ? ($validated['contract_start_date'] ?? $effectiveStartDate)
                : null;
            $contractEnd = $validated['contract_end_date']
                ?? ($contractStart ? Carbon::parse($contractStart)->addYear()->subDay()->toDateString() : null);

            $hourly = HourlyContractor::create([
                'employee_id' => $employee->employee_id,
                'first_contract_date' => $validated['first_contract_date'] ?? $contractStart,
                'job_classification' => StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null),
                'contract_start_date' => $contractStart,
                'contract_end_date' => $contractEnd,
                'weekly_hours' => $validated['weekly_hours'] ?? null,
            ]);

            if ($hasContractInput && $contractStart && $contractEnd) {
                $hourly->syncPrimaryContract([
                    'contract_number' => ! empty($validated['contract_number'])
                        ? $validated['contract_number']
                        : ContractorContract::nextContractNumberForDate($contractStart),
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $contractEnd,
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
            foreach ($qualInputs as $idx => $qItem) {
                [$univId] = $this->lookups->resolveUniversity(
                    $qItem['university_id'] ?? null,
                    null,
                    $qItem['country_id'] ?? null
                );

                $createdQual = EmployeeQualification::create([
                    'employee_id' => $employee->employee_id,
                    'qualification_level_id' => $qItem['qualification_level_id'],
                    'specialization_id' => $qItem['specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                    'university_id' => $univId,
                    'grade_or_gpa' => $qItem['grade_or_gpa'] ?? null,
                    'graduation_date' => $qItem['graduation_date'] ?? null,
                ]);
                $qualification = $createdQual;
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
                'grade_or_gpa' => $validated['grade_or_gpa'] ?? null,
                'graduation_date' => $gradDate,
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

        $decisionDocAttached = false;
        if ($request->hasFile('document_file')) {
            DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), [
                'document_type_id' => $validated['document_type_id'] ?? null,
                'qualification_id' => $decision ? null : $qualification?->qualification_id,
                'decision_id' => $decision?->decision_id,
                'document_title' => $validated['document_title'] ?? 'مسوغ التعيين الأولي',
                'auto_link_number' => $validated['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                'document_date' => $effectiveStartDate,
                'is_confidential' => false,
            ]);
            $decisionDocAttached = $decision !== null;
        }

        foreach ($validated['documents'] ?? [] as $idx => $docItem) {
            $docFile = $request->file("documents.{$idx}.document_file");
            if (! $docFile) {
                continue;
            }
            $linkDecision = $decision && ! $decisionDocAttached;
            DocumentStorageService::storeEmployeeDocument($employee, $docFile, [
                'document_type_id' => $docItem['document_type_id'] ?? null,
                'qualification_id' => $linkDecision ? null : $qualification?->qualification_id,
                'decision_id' => $linkDecision ? $decision->decision_id : null,
                'document_title' => $docItem['document_title'] ?? ('وثيقة مرفقة #'.($idx + 1)),
                'auto_link_number' => $docItem['auto_link_number'] ?? ($validated['decision_number'] ?? null),
                'document_date' => $effectiveStartDate,
                'is_confidential' => false,
            ]);
            if ($linkDecision) {
                $decisionDocAttached = true;
            }
        }
    }
}
