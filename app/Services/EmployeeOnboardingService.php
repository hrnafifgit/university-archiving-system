<?php

namespace App\Services;

use App\Events\Realtime\SidebarTabUpdated;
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
use App\Models\QualificationLevel;
use App\Models\Scopes\ActiveOnlyScope;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
            $this->attachInitialUnitAndEmployment($employee, $validated, $user, $effectiveStartDate);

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
            $this->attachInitialUnitAndEmployment($employee, $validated, $changeRequest->requestedBy, $effectiveStartDate);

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
                    'document_date' => $effectiveStartDate,
                    'is_confidential' => false,
                ]);
                if ($linkDecision) {
                    $decisionDocAttached = true;
                }
            }

            if (! empty($validated['_activate_user_id'])) {
                AppUser::withoutGlobalScope(ActiveOnlyScope::class)
                    ->where('user_id', $validated['_activate_user_id'])
                    ->update([
                        'employee_id' => $employee->employee_id,
                        'is_active' => true,
                    ]);
            }

            AppUser::withoutGlobalScope(ActiveOnlyScope::class)
                ->where('employee_id', $employee->employee_id)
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
            $staffType === 'hourly' => null,
            $rawEmpNumber !== '' => $rawEmpNumber,
            default => throw new \InvalidArgumentException('الرقم الوظيفي إلزامي للكوادر الأكاديمية والإدارية.'),
        };

        return Employee::create([
            'employee_number' => $empNumber,
            'national_id' => $validated['national_id'] ?? null,
            'full_name_ar' => $validated['full_name_ar'],
            'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'birth_governorate_id' => $validated['birth_governorate_id'] ?? null,
            'place_of_birth' => $validated['place_of_birth'] ?? null,
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'email' => $validated['email'] ?? null,
            'first_appointment_date' => $validated['first_appointment_date'] ?? ($validated['start_date'] ?? null),
            'appointing_authority_id' => $validated['appointing_authority_id'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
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
                foreach ($rankHistoryInputs as $rItem) {
                    AcademicRankHistory::create([
                        'employee_id' => $employee->employee_id,
                        'academic_rank_id' => $rItem['academic_rank_id'],
                        'start_date' => $rItem['start_date'] ?? ($validated['academic_appointment_date'] ?? $effectiveStartDate),
                    ]);
                }
            } elseif (! empty($validated['academic_rank_id'])) {
                AcademicRankHistory::create([
                    'employee_id' => $employee->employee_id,
                    'academic_rank_id' => $validated['academic_rank_id'],
                    'start_date' => $validated['academic_appointment_date'] ?? $effectiveStartDate,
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
                foreach ($gradeHistoryInputs as $gItem) {
                    AdministrativeGradeHistory::create([
                        'employee_id' => $employee->employee_id,
                        'job_grade_id' => $gItem['job_grade_id'],
                        'start_date' => $gItem['start_date'] ?? ($validated['admin_appointment_date'] ?? $effectiveStartDate),
                    ]);
                }
            } elseif (! empty($validated['job_grade_id'])) {
                AdministrativeGradeHistory::create([
                    'employee_id' => $employee->employee_id,
                    'job_grade_id' => $validated['job_grade_id'],
                    'start_date' => $validated['admin_appointment_date'] ?? $effectiveStartDate,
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
            ]);

            if ($hasContractInput && $contractStart && $contractEnd) {
                $hourly->syncPrimaryContract([
                    'contract_number' => ! empty($validated['contract_number'])
                        ? $validated['contract_number']
                        : ContractorContract::nextContractNumberForDate($contractStart),
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $contractEnd,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                ]);
            }
        }
    }

    private function attachInitialUnitAndEmployment(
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
            ($validated['staff_type'] ?? null) !== 'hourly'
            && (
                ! empty($validated['employment_status_id'])
                || ! empty($validated['job_position_id'])
                || ! empty($validated['job_title_id'])
            )
        ) {
            EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $validated['employment_status_id'] ?? null,
                'job_position_id' => $validated['job_position_id'] ?? null,
                'job_title_id' => $validated['job_title_id'] ?? null,
                'start_date' => $validated['start_date'] ?? $effectiveStartDate,
                'is_primary' => true,
            ]);
        }
    }

    private function resolveQualificationGradeId(array $source): ?int
    {
        return ! empty($source['qualification_grade_id']) ? (int) $source['qualification_grade_id'] : null;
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

                $qGradeId = $this->resolveQualificationGradeId($qItem);
                $createdQual = EmployeeQualification::create([
                    'employee_id' => $employee->employee_id,
                    'qualification_level_id' => $qItem['qualification_level_id'],
                    'specialization_id' => $qItem['specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                    'university_id' => $univId,
                    'qualification_grade_id' => $qGradeId,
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

            $fbGradeId = $this->resolveQualificationGradeId($validated);

            return EmployeeQualification::create([
                'employee_id' => $employee->employee_id,
                'qualification_level_id' => $validated['qualification_level_id'],
                'specialization_id' => $validated['qual_specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                'university_id' => $univId,
                'qualification_grade_id' => $fbGradeId,
                'graduation_date' => $gradDate,
            ]);
        }

        return null;
    }

    private function attachInitialDocuments(
        Employee $employee,
        Request $request,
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
                'document_date' => $effectiveStartDate,
                'is_confidential' => false,
            ]);
            if ($linkDecision) {
                $decisionDocAttached = true;
            }
        }
    }

    /**
     * التحديث المباشر الشامل لملف الكادر (حصراً لمدير النظام) مع مزامنة التخصص والوحدة والسجل والرتب والمؤهلات.
     */
    public function updateEmployeeProfile(
        Request $request,
        Employee $employee,
        array $validated,
        Collection $rankHistoryInputs
    ): Employee {
        return DB::transaction(function () use ($request, $employee, $validated, $rankHistoryInputs): Employee {
            Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->firstOrFail();

            $staffType = $validated['staff_type'];
            $rawEmpNumber = trim((string) ($validated['employee_number'] ?? ''));
            $empNumber = $staffType === 'hourly' ? null : ($rawEmpNumber !== '' ? $rawEmpNumber : null);

            $oldSnapshot = [
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'staff_type' => $employee->staff_type_label,
            ];

            $employee->update([
                'employee_number' => $empNumber,
                'national_id' => $validated['national_id'] ?? null,
                'full_name_ar' => $validated['full_name_ar'],
                'gender' => StaffConstants::normalizeGender($validated['gender']) ?? $employee->gender,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'birth_governorate_id' => $validated['birth_governorate_id'] ?? null,
                'place_of_birth' => $validated['place_of_birth'] ?? null,
                'phone_number' => $validated['phone_number'] ?? null,
                'address' => $validated['address'] ?? null,
                'email' => $validated['email'] ?? null,
                'first_appointment_date' => $validated['first_appointment_date'] ?? null,
                'appointing_authority_id' => $validated['appointing_authority_id'] ?? null,
                'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
                'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
            ]);

            $effectiveStartDate = $validated['start_date']
                ?? $validated['academic_appointment_date']
                ?? $validated['admin_appointment_date']
                ?? $validated['contract_start_date']
                ?? now()->toDateString();

            $this->syncEmployeeSubtypeOnUpdate($employee, $validated, $rankHistoryInputs, $effectiveStartDate);
            $this->syncPrimaryUnitAssignmentOnUpdate($employee, $validated, $effectiveStartDate);
            $this->syncPrimaryEmploymentRecordOnUpdate($employee, $validated, $effectiveStartDate);
            $lastQual = $this->syncQualificationsOnUpdate($employee, $validated);

            $decision = null;
            if (! empty($validated['decision_number'])) {
                $existingDecision = $employee->decisions()->where('decision_number', trim((string) $validated['decision_number']))->first();
                $decision = $existingDecision ?? EmployeeDecision::createForAssignment($employee, (string) $validated['decision_number'], [
                    'issue_date' => $effectiveStartDate,
                    'effective_start_date' => $effectiveStartDate,
                    'is_valid' => true,
                ]);
            }

            $this->attachInitialDocuments($employee, $request, $validated, $lastQual, $decision, $effectiveStartDate);

            AuditLogService::log('EMPLOYEE_UPDATE', 'employees', $employee->employee_id, $oldSnapshot, [
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'staff_type' => $staffType,
            ]);

            return $employee->fresh();
        });
    }

    /**
     * رفع تغييرات واجهة التعديل كطلبات اعتماد تسلسلية للمستخدمين من غير مدير النظام (دون تعديل مباشر للبيانات الرسمية).
     */
    public function submitDeferredEmployeeUpdateRequests(
        Request $request,
        Employee $employee,
        array $validated,
        AppUser $user,
        Collection $rankHistoryInputs
    ): int {
        $queuedCount = 0;
        $channel = $user->isFacultyAdmin() ? 'college_office' : 'web_portal';
        $unitId = $employee->current_unit?->organizational_unit_id ?? ($validated['organizational_unit_id'] ?? null);

        $dispatchPending = static function (ChangeRequest $cr) use ($user, $unitId): void {
            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $user->user_id,
                $unitId ? (string) $unitId : null
            ));
        };

        $staffType = $validated['staff_type'];
        $rawEmpNum = trim((string) ($validated['employee_number'] ?? ''));
        $empNumber = $staffType === 'hourly' ? null : ($rawEmpNum !== '' ? $rawEmpNum : $employee->employee_number);

        $empCandidates = [
            'full_name_ar' => $validated['full_name_ar'],
            'employee_number' => $empNumber,
            'national_id' => $validated['national_id'] ?? null,
            'gender' => StaffConstants::normalizeGender($validated['gender']) ?? $employee->gender,
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'email' => $validated['email'] ?? null,
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'birth_governorate_id' => $validated['birth_governorate_id'] ?? null,
            'place_of_birth' => $validated['place_of_birth'] ?? null,
            'first_appointment_date' => $validated['first_appointment_date'] ?? null,
            'appointing_authority_id' => $validated['appointing_authority_id'] ?? null,
            'exact_specialization_id' => $validated['exact_specialization_id'] ?? null,
            'appointment_qual_level_id' => $validated['appointment_qual_level_id'] ?? null,
        ];

        $empNew = [];
        $empOld = [];
        foreach ($empCandidates as $field => $val) {
            $oldVal = $employee->{$field} instanceof CarbonInterface
                ? $employee->{$field}->toDateString()
                : $employee->{$field};
            if ((string) ($oldVal ?? '') !== (string) ($val ?? '')) {
                $empNew[$field] = $val;
                $empOld[$field] = $oldVal;
            }
        }
        $stagedPhoto = null;
        if ($request->hasFile('photo_file')) {
            $stagedPhoto = DocumentStorageService::stagePendingWorkflowDocument(
                null,
                $request->file('photo_file'),
                ['jpg', 'jpeg', 'png'],
                'photo_file'
            );
            $empNew['_staged_photo'] = $stagedPhoto;
        }
        if ($empNew !== []) {
            $description = $stagedPhoto !== null && count($empNew) === 1
                ? 'طلب تحديث الصورة الشخصية للكادر من نموذج التعديل الشامل'
                : ($stagedPhoto !== null
                    ? 'طلب تعديل البيانات الأساسية والصورة الشخصية للكادر من نموذج التعديل الشامل'
                    : 'طلب تعديل البيانات الأساسية للكادر من نموذج التعديل الشامل');
            $cr = WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'personal_data',
                $empNew,
                'employees',
                $employee->employee_id,
                $empOld,
                $description,
                'modification',
                null,
                $channel
            );
            $dispatchPending($cr);
            $queuedCount++;
        }

        // مقارنة بيانات التسكين الوظيفي بالوحدة
        $curUnit = $employee->unitAssignments()->where('is_primary_unit', true)->orderByDesc('start_date')->first();
        if (! empty($validated['organizational_unit_id'])) {
            $newUnitId = (string) $validated['organizational_unit_id'];
            $newUnitStart = $validated['unit_start_date'] ?? ($curUnit?->start_date?->toDateString() ?? now()->toDateString());
            if ((string) ($curUnit?->organizational_unit_id ?? '') !== $newUnitId || (string) ($curUnit?->start_date?->toDateString() ?? '') !== (string) $newUnitStart) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'employment_data',
                    [
                        'organizational_unit_id' => $newUnitId,
                        'start_date' => $newUnitStart,
                        'is_primary_unit' => true,
                    ],
                    'employee_organizational_units',
                    null,
                    $curUnit ? [
                        'organizational_unit_id' => $curUnit->organizational_unit_id,
                        'start_date' => $curUnit->start_date?->toDateString(),
                    ] : null,
                    'طلب تعديل التسكين الإداري للوحدة من نموذج التعديل الشامل',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }
        }

        // مقارنة السجل الوظيفي للكوادر الدائمة فقط
        if ($staffType !== 'hourly' && (! empty($validated['employment_status_id']) || ! empty($validated['job_title_id']) || ! empty($validated['job_position_id']))) {
            $curEmpRec = $employee->employmentRecords()->where('is_primary', true)->whereNull('end_date')->first();
            $recCandidates = [
                'employment_status_id' => $validated['employment_status_id'] ?? null,
                'job_title_id' => $validated['job_title_id'] ?? null,
                'job_position_id' => $validated['job_position_id'] ?? null,
                'start_date' => $validated['start_date'] ?? ($curEmpRec?->start_date?->toDateString() ?? now()->toDateString()),
                'is_primary' => true,
            ];
            $recChanged = false;
            foreach (['employment_status_id', 'job_title_id', 'job_position_id', 'start_date'] as $k) {
                $oldVal = $k === 'start_date' ? $curEmpRec?->start_date?->toDateString() : $curEmpRec?->{$k};
                if ((string) ($oldVal ?? '') !== (string) ($recCandidates[$k] ?? '')) {
                    $recChanged = true;
                    break;
                }
            }
            if ($recChanged) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'employment_data',
                    $recCandidates,
                    'employment_records',
                    $curEmpRec?->employment_record_id,
                    $curEmpRec ? [
                        'employment_status_id' => $curEmpRec->employment_status_id,
                        'job_title_id' => $curEmpRec->job_title_id,
                        'job_position_id' => $curEmpRec->job_position_id,
                        'start_date' => $curEmpRec->start_date?->toDateString(),
                    ] : null,
                    'طلب تعديل السجل الوظيفي من نموذج التعديل الشامل',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }
        }

        // مقارنة المسار التخصصي (أكاديمي / إداري / متعاقد)
        if (in_array($staffType, ['academic', 'dual'], true)) {
            $curAcad = $employee->academicStaff;
            $newAcadDate = $validated['academic_appointment_date'] ?? null;
            if ((string) ($curAcad?->academic_appointment_date?->toDateString() ?? '') !== (string) ($newAcadDate ?? '')) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'academic_data',
                    ['academic_appointment_date' => $newAcadDate],
                    'academic_staff',
                    $curAcad ? $employee->employee_id : null,
                    $curAcad ? ['academic_appointment_date' => $curAcad->academic_appointment_date?->toDateString()] : null,
                    'طلب تعديل بيانات المسار الأكاديمي',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }
            foreach ($rankHistoryInputs as $rItem) {
                if (! empty($rItem['academic_rank_id'])) {
                    $cr = WorkflowService::submitChangeRequest(
                        $user,
                        $employee,
                        'academic_data',
                        [
                            'academic_rank_id' => $rItem['academic_rank_id'],
                            'start_date' => $rItem['start_date'] ?? now()->toDateString(),
                        ],
                        'academic_rank_histories',
                        null,
                        null,
                        'طلب إضافة رتبة علمية جديدة',
                        'modification',
                        null,
                        $channel
                    );
                    $dispatchPending($cr);
                    $queuedCount++;
                }
            }
        } elseif ($staffType === 'administrative') {
            $curAdm = $employee->administrativeStaff;
            $newAdmDate = $validated['admin_appointment_date'] ?? null;
            if ((string) ($curAdm?->admin_appointment_date?->toDateString() ?? '') !== (string) ($newAdmDate ?? '')) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'admin_data',
                    ['admin_appointment_date' => $newAdmDate],
                    'administrative_staff',
                    $curAdm ? $employee->employee_id : null,
                    $curAdm ? ['admin_appointment_date' => $curAdm->admin_appointment_date?->toDateString()] : null,
                    'طلب تعديل بيانات المسار الإداري',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }
        } elseif ($staffType === 'hourly') {
            $curHourly = $employee->hourlyContractor;
            $normClass = StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null);
            $newFirstDate = $validated['first_contract_date'] ?? null;
            if (! $curHourly || (string) $curHourly->job_classification !== $normClass || (string) ($curHourly->first_contract_date?->toDateString() ?? '') !== (string) ($newFirstDate ?? '')) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'hourly_data',
                    [
                        'first_contract_date' => $newFirstDate,
                        'job_classification' => $normClass,
                    ],
                    'hourly_contractors',
                    $curHourly ? $employee->employee_id : null,
                    $curHourly ? [
                        'first_contract_date' => $curHourly->first_contract_date?->toDateString(),
                        'job_classification' => $curHourly->job_classification,
                    ] : null,
                    'طلب تعديل بيانات المتعاقد بالساعات',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }

            if (! empty($validated['contract_start_date']) && ! empty($validated['contract_end_date'])) {
                $latestContract = $curHourly?->latestContract;
                $cStart = $validated['contract_start_date'];
                $cEnd = $validated['contract_end_date'];
                $cNum = $validated['contract_number'] ?? ($latestContract?->contract_number);
                $cHours = $validated['weekly_hours'] ?? null;
                $contractChanged = ! $latestContract
                    || (string) ($latestContract->contract_start_date?->toDateString() ?? '') !== (string) $cStart
                    || (string) ($latestContract->contract_end_date?->toDateString() ?? '') !== (string) $cEnd
                    || (string) ($latestContract->contract_number ?? '') !== (string) ($cNum ?? '')
                    || (string) ($latestContract->weekly_hours ?? '') !== (string) ($cHours ?? '');

                if ($contractChanged) {
                    $cr = WorkflowService::submitChangeRequest(
                        $user,
                        $employee,
                        'hourly_data',
                        [
                            'contract_number' => $cNum ?: ContractorContract::nextContractNumberForDate($cStart),
                            'contract_start_date' => $cStart,
                            'contract_end_date' => $cEnd,
                            'weekly_hours' => $cHours,
                        ],
                        'contractor_contracts',
                        $latestContract?->contract_id,
                        $latestContract ? [
                            'contract_number' => $latestContract->contract_number,
                            'contract_start_date' => $latestContract->contract_start_date?->toDateString(),
                            'contract_end_date' => $latestContract->contract_end_date?->toDateString(),
                            'weekly_hours' => $latestContract->weekly_hours,
                        ] : null,
                        'طلب تعديل بيانات عقد المتعاقد',
                        'modification',
                        null,
                        $channel
                    );
                    $dispatchPending($cr);
                    $queuedCount++;
                }
            }
        }

        // إضافة مؤهلات جديدة كطلبات اعتماد
        foreach ($validated['qualifications'] ?? [] as $qItem) {
            if (is_array($qItem) && empty($qItem['qualification_id']) && ! empty($qItem['qualification_level_id'])) {
                $cr = WorkflowService::submitChangeRequest(
                    $user,
                    $employee,
                    'qualifications',
                    [
                        'qualification_level_id' => $qItem['qualification_level_id'],
                        'specialization_id' => $qItem['specialization_id'] ?? null,
                        'university_id' => $qItem['university_id'] ?? null,
                        'graduation_date' => $qItem['graduation_date'] ?? null,
                        'qualification_grade_id' => $qItem['qualification_grade_id'] ?? null,
                    ],
                    'employee_qualifications',
                    null,
                    null,
                    'طلب إضافة مؤهل علمي جديد',
                    'modification',
                    null,
                    $channel
                );
                $dispatchPending($cr);
                $queuedCount++;
            }
        }

        return $queuedCount;
    }

    private function syncEmployeeSubtypeOnUpdate(
        Employee $employee,
        array $validated,
        Collection $rankHistoryInputs,
        string $effectiveStartDate
    ): void {
        $staffType = $validated['staff_type'];

        if (in_array($staffType, ['academic', 'dual'], true)) {
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();
            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();

            AcademicStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                ['academic_appointment_date' => $validated['academic_appointment_date'] ?? ($validated['start_date'] ?? null)]
            );

            foreach ($rankHistoryInputs as $rItem) {
                if (empty($rItem['academic_rank_id'])) {
                    continue;
                }
                $newStart = $rItem['start_date'] ?? ($validated['academic_appointment_date'] ?? $effectiveStartDate);
                AcademicRankHistory::updateOrCreate([
                    'employee_id' => $employee->employee_id,
                    'academic_rank_id' => $rItem['academic_rank_id'],
                    'start_date' => $newStart,
                ], []);
            }

            return;
        }

        if ($staffType === 'administrative') {
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();
            AcademicStaff::where('employee_id', $employee->employee_id)->delete();

            AdministrativeStaff::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                ['admin_appointment_date' => $validated['admin_appointment_date'] ?? ($validated['start_date'] ?? null)]
            );

            $gradeInputs = collect($validated['grade_histories'] ?? [])
                ->filter(fn ($g) => is_array($g) && ! empty($g['job_grade_id']))
                ->values();

            foreach ($gradeInputs as $gItem) {
                $newStart = $gItem['start_date'] ?? ($validated['admin_appointment_date'] ?? $effectiveStartDate);
                AdministrativeGradeHistory::updateOrCreate([
                    'employee_id' => $employee->employee_id,
                    'job_grade_id' => $gItem['job_grade_id'],
                    'start_date' => $newStart,
                ], []);
            }

            return;
        }

        if ($staffType === 'hourly') {
            EmploymentRecord::where('employee_id', $employee->employee_id)->delete();
            AcademicStaff::where('employee_id', $employee->employee_id)->delete();
            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();

            $contractStart = $validated['contract_start_date'] ?? $effectiveStartDate;
            $contractEnd = $validated['contract_end_date'] ?? Carbon::parse($contractStart)->addYear()->subDay()->toDateString();

            $hourly = HourlyContractor::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                [
                    'first_contract_date' => $validated['first_contract_date'] ?? $contractStart,
                    'job_classification' => StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null),
                ]
            );

            if (! empty($validated['contract_start_date']) || ! empty($validated['contract_end_date']) || ! empty($validated['weekly_hours']) || ! empty($validated['contract_number'])) {
                $targetContract = ! empty($validated['contract_id'])
                    ? ContractorContract::where('employee_id', $employee->employee_id)->where('contract_id', $validated['contract_id'])->first()
                    : $hourly->latestContract;

                $contractPayload = [
                    'contract_number' => ! empty($validated['contract_number'])
                        ? $validated['contract_number']
                        : ($targetContract?->contract_number ?: ContractorContract::nextContractNumberForDate($contractStart)),
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $contractEnd,
                    'weekly_hours' => $validated['weekly_hours'] ?? null,
                ];

                if ($targetContract) {
                    $targetContract->update($contractPayload);
                } else {
                    $hourly->syncPrimaryContract($contractPayload);
                }
            }
        }
    }

    private function syncPrimaryUnitAssignmentOnUpdate(Employee $employee, array $validated, string $effectiveStartDate): void
    {
        $targetUnitId = $validated['organizational_unit_id'] ?? null;
        if (! $targetUnitId) {
            return;
        }

        $unitStart = $validated['unit_start_date'] ?? $effectiveStartDate;
        $currentOpen = EmployeeUnitAssignment::where('employee_id', $employee->employee_id)
            ->where('is_primary_unit', true)
            ->orderByDesc('start_date')
            ->first();

        if ($currentOpen && (string) $currentOpen->organizational_unit_id === (string) $targetUnitId) {
            if ((string) ($currentOpen->start_date?->toDateString() ?? '') !== (string) $unitStart) {
                $currentOpen->update(['start_date' => $unitStart]);
            }

            return;
        }

        if ($currentOpen) {
            $currentOpen->update([
                'is_primary_unit' => false,
            ]);
        }

        EmployeeUnitAssignment::updateOrCreate([
            'employee_id' => $employee->employee_id,
            'organizational_unit_id' => $targetUnitId,
            'start_date' => $unitStart,
        ], [
            'is_primary_unit' => true,
        ]);
    }

    private function syncPrimaryEmploymentRecordOnUpdate(Employee $employee, array $validated, string $effectiveStartDate): void
    {
        if (($validated['staff_type'] ?? null) === 'hourly') {
            return;
        }

        $hasFields = ! empty($validated['employment_status_id'])
            || ! empty($validated['job_position_id'])
            || ! empty($validated['job_title_id']);
        if (! $hasFields) {
            return;
        }

        $currentOpen = EmploymentRecord::where('employee_id', $employee->employee_id)
            ->where('is_primary', true)
            ->whereNull('end_date')
            ->first();

        $payload = [
            'employment_status_id' => $validated['employment_status_id'] ?? $currentOpen?->employment_status_id,
            'job_position_id' => $validated['job_position_id'] ?? null,
            'job_title_id' => $validated['job_title_id'] ?? null,
            'start_date' => $validated['start_date'] ?? ($currentOpen?->start_date?->toDateString() ?? $effectiveStartDate),
        ];

        if ($currentOpen) {
            $changed = (string) ($currentOpen->employment_status_id ?? '') !== (string) ($payload['employment_status_id'] ?? '')
                || (string) ($currentOpen->job_position_id ?? '') !== (string) ($payload['job_position_id'] ?? '')
                || (string) ($currentOpen->job_title_id ?? '') !== (string) ($payload['job_title_id'] ?? '')
                || (string) ($currentOpen->start_date?->toDateString() ?? '') !== (string) ($payload['start_date'] ?? '');

            if ($changed) {
                $currentOpen->update($payload);
            }
        } else {
            EmploymentRecord::create(array_merge($payload, [
                'employee_id' => $employee->employee_id,
                'is_primary' => true,
            ]));
        }
    }

    private function syncQualificationsOnUpdate(Employee $employee, array $validated): ?EmployeeQualification
    {
        $levelOrders = QualificationLevel::pluck('level_order', 'qualification_level_id');
        $qualInputs = collect($validated['qualifications'] ?? [])
            ->filter(fn ($q) => is_array($q) && ! empty($q['qualification_level_id']))
            ->sortBy(fn ($q) => (int) ($levelOrders[$q['qualification_level_id']] ?? 0))
            ->values();

        if ($qualInputs->isEmpty()) {
            return $employee->qualifications()->orderByDesc('graduation_date')->first();
        }

        $existingById = EmployeeQualification::where('employee_id', $employee->employee_id)->get()->keyBy('qualification_id');
        $lastQual = null;

        foreach ($qualInputs as $qItem) {
            [$univId] = $this->lookups->resolveUniversity(
                $qItem['university_id'] ?? null,
                null,
                $qItem['country_id'] ?? null
            );

            $updGradeId = $this->resolveQualificationGradeId($qItem);
            $payload = [
                'qualification_level_id' => $qItem['qualification_level_id'],
                'specialization_id' => $qItem['specialization_id'] ?? ($validated['exact_specialization_id'] ?? null),
                'university_id' => $univId,
                'qualification_grade_id' => $updGradeId,
                'graduation_date' => $qItem['graduation_date'] ?? null,
            ];

            $qId = $qItem['qualification_id'] ?? null;
            if ($qId && $existingById->has($qId)) {
                $existing = $existingById->get($qId);
                $changed = (string) $existing->qualification_level_id !== (string) $payload['qualification_level_id']
                    || (string) ($existing->specialization_id ?? '') !== (string) ($payload['specialization_id'] ?? '')
                    || (string) ($existing->university_id ?? '') !== (string) ($payload['university_id'] ?? '')
                    || (string) ($existing->qualification_grade_id ?? '') !== (string) ($payload['qualification_grade_id'] ?? '')
                    || (string) ($existing->graduation_date?->toDateString() ?? '') !== (string) ($payload['graduation_date'] ?? '');
                if ($changed) {
                    $existing->update($payload);
                }
                $lastQual = $existing;
            } else {
                $lastQual = EmployeeQualification::create(array_merge([
                    'employee_id' => $employee->employee_id,
                ], $payload));
            }
        }

        return $lastQual;
    }
}
