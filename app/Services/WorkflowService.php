<?php

namespace App\Services;

use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\Scopes\ActiveOnlyScope;
use App\Services\Concerns\ManagesApprovalChain;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class WorkflowService
{
    use ManagesApprovalChain;

    public const LEVEL_ORDER = [
        'dept' => 1,
        'faculty' => 2,
        'university' => 3,
        'system' => 4,
    ];

    public const LEVEL_LABELS_AR = [
        'requester' => 'مقدم الطلب',
        'dept' => 'رئاسة القسم',
        'faculty' => 'عمادة الكلية / المركز',
        'university' => 'الجهة المختصة بالجامعة',
        'system' => 'مدير النظام (الاعتماد النهائي)',
    ];

    /**
     * التحقق المسبق من توافق حمولة طلب التعديل مع جداول وقيود قاعدة البيانات قبل حفظه.
     *
     * @return array<string, string>
     */
    public static function validateChangeRequestPayload(
        Employee $employee,
        ?string $targetTable,
        ?string $targetRecordId,
        array $requestedValues,
        string $category
    ): array {
        $table = (string) ($targetTable ?? '');

        if ($table !== '' && ! array_key_exists($table, StaffConstants::WORKFLOW_ALLOWED_FIELDS)) {
            return ['target_table' => 'الجدول المستهدف غير مدعوم في منظومة سير العمل.'];
        }

        if ($table === 'academic_rank_histories' && ! $employee->isAcademic()) {
            return ['target_table' => 'سجل التدرج العلمي يقتصر على الكادر الأكاديمي فقط.'];
        }

        $effectiveTargetRecordId = (string) ($requestedValues['_target_composite'] ?? $targetRecordId ?? '');
        if ($effectiveTargetRecordId !== '') {
            if ($table === '') {
                return ['target_table' => 'يجب تحديد الجدول المستهدف عند تمرير معرف سجل محدد.'];
            }
            if (! self::recordBelongsToEmployee($employee->employee_id, $table, $effectiveTargetRecordId)) {
                return ['target_record_id' => 'السجل المستهدف غير موجود أو لا يخص ملف الكادر المحدد.'];
            }
        }

        if ($table === '') {
            return [];
        }

        $filtered = StaffConstants::filterWorkflowValues($table, $requestedValues);
        if (empty($filtered)) {
            if (! in_array($category, ['document_upload', 'other'], true)) {
                return ['requested_values' => 'لا توجد حقول صالحة أو مسموحة للتعديل في الجدول المستهدف.'];
            }

            return [];
        }

        $isNewRecord = empty($targetRecordId);
        $rules = self::rulesForWorkflowTable($table, $employee, $isNewRecord);
        $validator = Validator::make($filtered, $rules);

        if ($validator->fails()) {
            return ['requested_values' => $validator->errors()->first()];
        }

        $careerService = app(CareerProgressionService::class);

        if ($table === 'academic_rank_histories' && ! empty($filtered['academic_rank_id'])) {
            $rankError = $careerService->validateAcademicRankAssignment(
                $employee,
                (string) $filtered['academic_rank_id'],
                (string) ($filtered['start_date'] ?? now()->toDateString()),
                true,
                ! empty($targetRecordId) ? (string) $targetRecordId : null
            );
            if ($rankError !== null) {
                return ['requested_values' => $rankError];
            }
        }

        if ($table === 'administrative_grade_histories' && ! empty($filtered['job_grade_id'])) {
            $gradeError = $careerService->validateAdminGradeAssignment(
                $employee,
                (string) $filtered['job_grade_id'],
                (string) ($filtered['start_date'] ?? now()->toDateString()),
                true,
                ! empty($targetRecordId) ? (string) $targetRecordId : null
            );
            if ($gradeError !== null) {
                return ['requested_values' => $gradeError];
            }
        }

        if ($table === 'employee_qualifications' && ! empty($filtered['qualification_level_id'])) {
            $qualError = $careerService->validateQualificationRules(
                $employee,
                (int) $filtered['qualification_level_id'],
                isset($filtered['specialization_id']) ? (string) $filtered['specialization_id'] : null,
                isset($filtered['university_id']) ? (string) $filtered['university_id'] : null,
                ! empty($targetRecordId) ? (string) $targetRecordId : null,
                $filtered['graduation_date'] ?? null,
            );
            if ($qualError !== null) {
                return ['requested_values' => $qualError];
            }
        }

        if ($table === 'employment_records') {
            if ($employee->isHourly()) {
                return ['requested_values' => 'المتعاقد بالساعات لا يملك سجلاً وظيفياً؛ تُدار عقوده من قسم العقود.'];
            }

            $isPrimary = array_key_exists('is_primary', $filtered) ? (bool) $filtered['is_primary'] : true;
            $leadershipError = $careerService->validateLeadershipTitleAssignment(
                $employee,
                $filtered['job_title_id'] ?? null,
                null,
                $isPrimary,
                $filtered['end_date'] ?? null
            );
            if ($leadershipError !== null) {
                return ['requested_values' => $leadershipError];
            }
        }

        if ($table === 'employee_organizational_units' && ! empty($filtered['organizational_unit_id'])) {
            $isPrimaryUnit = array_key_exists('is_primary_unit', $filtered) ? (bool) $filtered['is_primary_unit'] : true;
            $activeTitleId = EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->whereNull('end_date')
                ->value('job_title_id');
            $unitErr = $careerService->validateLeadershipTitleAssignment(
                $employee,
                $activeTitleId ? (string) $activeTitleId : null,
                (string) $filtered['organizational_unit_id'],
                $isPrimaryUnit,
                null
            );
            if ($unitErr !== null) {
                return ['requested_values' => $unitErr];
            }
        }

        if ($table === 'documents') {
            if (! empty($filtered['qualification_id'])) {
                $qualBelongs = EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->where('qualification_id', $filtered['qualification_id'])
                    ->exists();
                if (! $qualBelongs) {
                    return ['requested_values' => 'المؤهل المحدد للربط لا يخص ملف الكادر المعني.'];
                }
            }
            if (! empty($filtered['decision_id'])) {
                if (! DocumentStorageService::decisionBelongsToEmployee((string) $filtered['decision_id'], (string) $employee->employee_id)) {
                    return ['requested_values' => 'القرار الإداري المحدد للربط لا يخص ملف الكادر المعني.'];
                }
            }
            if (! empty($filtered['contract_id'])) {
                $contractBelongs = ContractorContract::where('employee_id', $employee->employee_id)
                    ->where('contract_id', $filtered['contract_id'])
                    ->exists();
                if (! $contractBelongs) {
                    return ['requested_values' => 'العقد المحدد للربط لا يخص ملف الكادر المعني.'];
                }
            }
        }

        if ($table === 'employees') {
            $dob = $filtered['date_of_birth'] ?? $employee->date_of_birth?->toDateString();
            $appt = $filtered['first_appointment_date'] ?? $employee->first_appointment_date?->toDateString();
            $ageErr = $careerService->validateAppointmentAge($dob, $appt);
            if ($ageErr !== null) {
                return ['requested_values' => $ageErr];
            }
        }

        return [];
    }

    private static function recordBelongsToEmployee(string $employeeId, string $table, string $recordId): bool
    {
        $parts = explode('|', $recordId, 2);

        return match ($table) {
            'employees' => $recordId === $employeeId && Employee::where('employee_id', $recordId)->exists(),
            'academic_staff' => $recordId === $employeeId && AcademicStaff::where('employee_id', $recordId)->exists(),
            'administrative_staff' => $recordId === $employeeId && AdministrativeStaff::where('employee_id', $recordId)->exists(),
            'hourly_contractors' => $recordId === $employeeId && HourlyContractor::where('employee_id', $recordId)->exists(),
            'contractor_contracts' => ContractorContract::where('employee_id', $employeeId)->where('contract_id', $recordId)->exists(),
            'employee_organizational_units' => count($parts) === 2
                ? EmployeeUnitAssignment::where('employee_id', $employeeId)
                    ->where('organizational_unit_id', $parts[0])
                    ->where('start_date', $parts[1])
                    ->exists()
                : (Str::isUuid($recordId)
                    && ($recordId === $employeeId
                        || EmployeeUnitAssignment::where('employee_id', $employeeId)->where('organizational_unit_id', $recordId)->exists())),
            'academic_rank_histories' => count($parts) === 2
                ? AcademicRankHistory::where('employee_id', $employeeId)
                    ->where('academic_rank_id', $parts[0])
                    ->where('start_date', $parts[1])
                    ->exists()
                : (Str::isUuid($recordId)
                    && ($recordId === $employeeId
                        || AcademicRankHistory::where('employee_id', $employeeId)->where('academic_rank_id', $recordId)->exists())),
            'administrative_grade_histories' => count($parts) === 2
                ? AdministrativeGradeHistory::where('employee_id', $employeeId)
                    ->where('job_grade_id', $parts[0])
                    ->where('start_date', $parts[1])
                    ->exists()
                : (Str::isUuid($recordId)
                    && ($recordId === $employeeId
                        || AdministrativeGradeHistory::where('employee_id', $employeeId)->where('job_grade_id', $recordId)->exists())),
            'employment_records' => EmploymentRecord::where('employee_id', $employeeId)->where('employment_record_id', $recordId)->exists(),
            'employee_qualifications' => EmployeeQualification::where('employee_id', $employeeId)->where('qualification_id', $recordId)->exists(),
            'employee_decisions' => EmployeeDecision::where('decision_id', $recordId)
                ->whereHas('employees', fn ($q) => $q->where('employees.employee_id', $employeeId))
                ->exists(),
            'documents' => Document::where('employee_id', $employeeId)->where('document_id', $recordId)->exists(),
            'document_versions' => DocumentVersion::where('document_version_id', $recordId)
                ->whereHas('document', fn ($q) => $q->where('employee_id', $employeeId))
                ->exists()
                || Document::where('employee_id', $employeeId)->where('document_id', $recordId)->exists(),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function rulesForWorkflowTable(string $table, Employee $employee, bool $isNewRecord): array
    {
        $empId = $employee->employee_id;

        return match ($table) {
            'employees' => [
                'full_name_ar' => 'sometimes|required|string|max:250',
                'gender' => 'sometimes|required|in:male,female,M,F,ذكر,أنثى',
                'date_of_birth' => 'nullable|date',
                'birth_governorate_id' => 'nullable|integer|exists:governorates,governorate_id',
                'place_of_birth' => 'nullable|string|max:180',
                'national_id' => [
                    'nullable',
                    'string',
                    'max:50',
                ],
                'phone_number' => 'nullable|string|max:40',
                'address' => 'nullable|string|max:255',
                'email' => 'nullable|email|max:180',
                'first_appointment_date' => 'nullable|date',
                'appointing_authority_id' => 'nullable|integer|exists:appointing_authorities,appointing_authority_id',
                'exact_specialization_id' => 'nullable|uuid|exists:specializations,specialization_id',
                'appointment_qual_level_id' => 'nullable|integer|exists:qualification_levels,qualification_level_id',
            ],
            'academic_staff' => [
                'academic_appointment_date' => 'nullable|date',
            ],
            'administrative_staff' => [
                'admin_appointment_date' => 'nullable|date',
            ],
            'hourly_contractors' => [
                'first_contract_date' => 'nullable|date',
                'job_classification' => 'nullable|in:academic,administrative,أكاديمي,إداري',
            ],
            'contractor_contracts' => [
                'contract_number' => 'nullable|string|max:60',
                'weekly_hours' => 'nullable|integer|min:1|max:168',
                'contract_start_date' => ($isNewRecord ? 'required' : 'sometimes|required').'|date',
                'contract_end_date' => ($isNewRecord ? 'required' : 'sometimes|required').'|date|after_or_equal:contract_start_date',
            ],
            'employee_organizational_units' => [
                'organizational_unit_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:organizational_units,organizational_unit_id',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'is_primary_unit' => 'nullable|boolean',
            ],
            'academic_rank_histories' => [
                'academic_rank_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:academic_ranks,academic_rank_id',
                'start_date' => 'nullable|date',
            ],
            'employment_records' => [
                'employment_status_id' => 'nullable|integer|exists:employment_statuses,employment_status_id',
                'job_position_id' => 'nullable|integer|exists:job_positions,job_position_id',
                'job_title_id' => 'nullable|uuid|exists:job_titles,job_title_id',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'is_primary' => 'nullable|boolean',
            ],
            'administrative_grade_histories' => [
                'job_grade_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:job_grades,job_grade_id',
                'start_date' => 'nullable|date',
            ],
            'documents' => [
                'document_type_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:document_types,document_type_id',
                'document_title' => ($isNewRecord ? 'required' : 'sometimes|required').'|string|max:250',
                'document_date' => 'nullable|date',
                'qualification_id' => 'nullable|uuid|exists:employee_qualifications,qualification_id',
                'decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
                'contract_id' => 'nullable|uuid|exists:contractor_contracts,contract_id',
                'is_confidential' => 'nullable|boolean',
            ],
            'document_versions' => [
                'document_id' => 'nullable|uuid|exists:documents,document_id',
                'document_version_id' => 'nullable|uuid|exists:document_versions,document_version_id',
            ],
            'employee_qualifications' => [
                'qualification_level_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|integer|exists:qualification_levels,qualification_level_id',
                'specialization_id' => 'nullable|uuid|exists:specializations,specialization_id',
                'university_id' => 'nullable|uuid|exists:universities,university_id',
                'qualification_grade_id' => 'nullable|integer|exists:qualification_grades,qualification_grade_id',
                'graduation_date' => 'nullable|date',
            ],
            'employee_decisions' => [
                'decision_type_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|integer|exists:decision_types,decision_type_id',
                'decision_number' => 'nullable|string|max:100',
                'issue_date' => ($isNewRecord ? 'required' : 'sometimes|required').'|date',
                'effective_start_date' => ($isNewRecord ? 'required' : 'sometimes|required').'|date',
                'effective_end_date' => 'nullable|date|after_or_equal:effective_start_date',
                'is_valid' => 'nullable|boolean',
                'statement' => 'nullable|string|max:4000',
            ],
            default => [],
        };
    }

    public static function deriveCompetentAuthority(
        ?Employee $employee,
        string $category,
        ?string $targetTable = null,
        ?string $requestType = null,
        array $requestedValues = []
    ): string {
        if (
            in_array($targetTable, ['documents', 'document_versions'], true)
            || $category === 'document_upload'
            || $requestType === 'document_attachment'
        ) {
            return 'archive';
        }

        if ($targetTable === 'employee_decisions') {
            return 'legal_affairs';
        }

        if (
            in_array($targetTable, ['academic_staff', 'academic_rank_histories'], true)
            || in_array($category, ['academic_data', 'rank_data'], true)
        ) {
            return 'academic_affairs';
        }

        if (
            in_array($targetTable, ['administrative_staff', 'administrative_grade_histories'], true)
            || $category === 'admin_data'
        ) {
            return 'hr';
        }

        if ($employee === null) {
            $staffType = strtolower((string) ($requestedValues['staff_type'] ?? ''));
            if (in_array($staffType, ['academic', 'dual'], true)) {
                return 'academic_affairs';
            }
            if ($staffType === 'hourly') {
                return StaffConstants::normalizeHourlyClassification($requestedValues['job_classification'] ?? null) === 'academic'
                    ? 'academic_affairs'
                    : 'hr';
            }

            return 'hr';
        }

        if (
            in_array($targetTable, ['hourly_contractors', 'contractor_contracts'], true)
            || $category === 'hourly_data'
            || $employee->isHourly()
        ) {
            $employee->loadMissing('hourlyContractor');
            $class = $employee->hourlyContractor?->normalizedClassification() ?? 'administrative';

            return $class === 'academic' ? 'academic_affairs' : 'hr';
        }

        if ($employee->primaryCategory() === 'academic') {
            return 'academic_affairs';
        }

        return 'hr';
    }

    public static function submitChangeRequest(
        AppUser $user,
        ?Employee $employee,
        string $category,
        array $requestedValues,
        ?string $targetTable = null,
        ?string $targetRecordId = null,
        ?array $oldValues = null,
        ?string $notes = null,
        string $requestType = 'modification',
        ?string $competentAuthority = null,
        string $requestChannel = 'web_portal'
    ): ChangeRequest {
        if (! $user->isSuperAdmin() && $competentAuthority === 'system_admin') {
            throw new \InvalidArgumentException('لا يمكن لغير مدير النظام توجيه الطلب مباشرة إلى إدارة النظام.');
        }

        $targetTable = $targetTable !== null && trim($targetTable) !== '' ? trim($targetTable) : null;
        $targetRecordId = $targetRecordId !== null && trim($targetRecordId) !== '' ? trim($targetRecordId) : null;
        if ($targetRecordId !== null && ! Str::isUuid($targetRecordId)) {
            $requestedValues['_target_composite'] = $targetRecordId;
            $compositeParts = explode('|', $targetRecordId, 2);
            $targetRecordId = Str::isUuid($compositeParts[0] ?? '') ? $compositeParts[0] : null;
        }

        $resolvedAuthority = ($user->isSuperAdmin() && $competentAuthority !== null && $competentAuthority !== '')
            ? $competentAuthority
            : self::deriveCompetentAuthority($employee, $category, $targetTable, $requestType, $requestedValues);

        return DB::transaction(function () use ($user, $employee, $category, $requestedValues, $targetTable, $targetRecordId, $notes, $requestType, $resolvedAuthority, $requestChannel) {
            if ($employee) {
                Employee::where('employee_id', $employee->employee_id)->lockForUpdate()->first();

                if ($existingOpen = self::findIdenticalOpenRequest(
                    $employee->employee_id,
                    $user->user_id,
                    $requestType,
                    $category,
                    $targetTable,
                    $targetRecordId,
                    $requestedValues
                )) {
                    return $existingOpen;
                }
            }

            $encryptedRequestedValues = self::encryptPiiFields($requestedValues);
            if ($notes !== null && trim($notes) !== '') {
                $encryptedRequestedValues['_notes'] = trim($notes);
            }
            if ($requestChannel !== '') {
                $encryptedRequestedValues['_request_channel'] = $requestChannel;
            }

            $changeRequest = ChangeRequest::create([
                'employee_id' => $employee?->employee_id,
                'requested_by_user_id' => $user->user_id,
                'request_type' => $requestType,
                'target_table' => $targetTable,
                'target_record_id' => $targetRecordId,
                'requested_values' => $encryptedRequestedValues,
                'status' => 'pending',
                'submitted_at' => now(),
            ]);

            AuditLogService::log('SUBMIT_CHANGE_REQUEST', 'change_requests', $changeRequest->request_id, null, [
                'request_type' => $requestType,
                'competent_authority' => $resolvedAuthority,
                'request_channel' => $requestChannel,
                'category' => $category,
                'employee_id' => $employee?->employee_id,
                'requested_by' => $user->username,
            ]);

            DB::afterCommit(function () {
                OperationalAlertService::clearSnapshotCache();
                StaffConstants::clearStatsCache();
            });

            return $changeRequest;
        });
    }

    /**
     * التحقق من وجود طلب مفتوح مطابق تماماً لنفس المستخدم والكادر لمنع التكرار عند الإرسال المزدوج.
     */
    private static function findIdenticalOpenRequest(
        string $employeeId,
        string $requestedByUserId,
        string $requestType,
        string $category,
        ?string $targetTable,
        ?string $targetRecordId,
        array $requestedValues
    ): ?ChangeRequest {
        $candidates = ChangeRequest::where('employee_id', $employeeId)
            ->where('requested_by_user_id', $requestedByUserId)
            ->where('request_type', $requestType)
            ->whereIn('status', ['pending', 'in_review'])
            ->where(function (Builder $q) use ($targetTable) {
                if ($targetTable === null || $targetTable === '') {
                    $q->whereNull('target_table')->orWhere('target_table', '');
                } else {
                    $q->where('target_table', $targetTable);
                }
            })
            ->where(function (Builder $q) use ($targetRecordId) {
                if ($targetRecordId === null || $targetRecordId === '') {
                    $q->whereNull('target_record_id');
                } else {
                    $q->where('target_record_id', $targetRecordId);
                }
            })
            ->orderByDesc('submitted_at')
            ->get();

        $needle = json_encode(self::normalizePayloadForComparison($requestedValues), JSON_UNESCAPED_UNICODE);

        foreach ($candidates as $candidate) {
            $existing = json_encode(
                self::normalizePayloadForComparison(is_array($candidate->requested_values) ? $candidate->requested_values : []),
                JSON_UNESCAPED_UNICODE
            );
            if ($existing === $needle) {
                return $candidate;
            }
        }

        return null;
    }

    private static function normalizePayloadForComparison(mixed $value, string $fieldKey = ''): mixed
    {
        if (! is_array($value)) {
            if (is_string($value) && in_array($fieldKey, ['national_id', 'phone_number'], true)) {
                try {
                    return EncryptionAtRestService::decryptString($value, 'pii');
                } catch (\Throwable) {
                    return $value;
                }
            }

            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $k => $v) {
            $value[$k] = self::normalizePayloadForComparison($v, (string) $k);
        }

        return $value;
    }

    /**
     * تشفير الحقول الشخصية الحساسة قبل حفظها في حقول JSONB لطلبات التعديل.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private static function encryptPiiFields(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach (['national_id', 'phone_number'] as $piiKey) {
            if (array_key_exists($piiKey, $values) && $values[$piiKey] !== null && $values[$piiKey] !== '') {
                $values[$piiKey] = EncryptionAtRestService::encryptString((string) $values[$piiKey], 'pii');
            }
        }

        return $values;
    }

    public static function processApproval(
        ChangeRequest $changeRequest,
        AppUser $approver,
        string $action,
        ?string $level = null,
        ?string $notes = null,
        ?string $signature = null
    ): ChangeRequestApproval {
        // يُحدَّد مستوى الاعتماد حصراً من صلاحية المعتمد الفعلية لمنع تمرير مستوى أعلى
        $actingLevel = self::actingApprovalLevel($approver);
        $resolvedLevel = ($actingLevel === null && $approver->isSuperAdmin())
            ? 'system'
            : ($actingLevel ?? ($level ?? 'dept'));

        return DB::transaction(function () use ($changeRequest, $approver, $action, $resolvedLevel, $notes) {
            $lockedRequest = ChangeRequest::with('employee')
                ->where('request_id', $changeRequest->request_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($err = self::validateProcessAction($approver, $lockedRequest, $action, $resolvedLevel)) {
                throw new \RuntimeException($err['message']);
            }

            $approval = ChangeRequestApproval::create([
                'request_id' => $lockedRequest->request_id,
                'approver_user_id' => $approver->user_id,
                'approval_level' => $resolvedLevel,
                'action' => $action,
                'notes' => $notes,
                'acted_at' => now(),
            ]);

            if ($action === 'rejected') {
                // الرفض من أي مستوى يوقف المسار نهائياً ويحذف الملفات المؤقتة
                $lockedRequest->update([
                    'status' => 'rejected',
                ]);
                if (is_array($lockedRequest->requested_values)) {
                    if (! empty($lockedRequest->requested_values['_staged_file'])) {
                        DocumentStorageService::deleteStagedWorkflowDocument($lockedRequest->requested_values['_staged_file']);
                    }
                    if (! empty($lockedRequest->requested_values['_staged_photo'])) {
                        DocumentStorageService::deleteStagedWorkflowDocument($lockedRequest->requested_values['_staged_photo']);
                    }
                    foreach ($lockedRequest->requested_values['_staged_documents'] ?? [] as $sDoc) {
                        if (is_array($sDoc['staged_meta'] ?? null)) {
                            DocumentStorageService::deleteStagedWorkflowDocument($sDoc['staged_meta']);
                        }
                    }
                }
            } elseif ($action === 'approved') {
                if ($resolvedLevel === 'system') {
                    if ($lockedRequest->request_type === 'accreditation' && $lockedRequest->employee_id === null) {
                        if ($lockedRequest->target_table === 'app_users') {
                            $activateUserId = $lockedRequest->requested_values['_activate_user_id']
                                ?? $lockedRequest->target_record_id;
                            if (! $activateUserId) {
                                throw new \RuntimeException('تعذر تفعيل الحساب لعدم توفر معرّف المستخدم المرتبط بالطلب.');
                            }
                            $targetUser = AppUser::withoutGlobalScope(ActiveOnlyScope::class)
                                ->where('user_id', $activateUserId)
                                ->lockForUpdate()
                                ->first();
                            if (! $targetUser) {
                                throw new \RuntimeException('تعذر تفعيل الحساب لأن سجل المستخدم المرتبط بالطلب غير موجود.');
                            }
                            $targetUser->update(['is_active' => true]);
                            $lockedRequest->update(['status' => 'applied']);
                        } else {
                            $createdEmployee = app(EmployeeOnboardingService::class)->materializeApprovedEmployeeRequest($lockedRequest);
                            $lockedRequest->update([
                                'employee_id' => $createdEmployee->employee_id,
                                'status' => 'applied',
                            ]);
                        }
                    } else {
                        // قفل صف الكادر لمنع تضارب وتكدس الاعتمادات المتزامنة لطلبات مختلفة لنفس الموظف
                        $employee = $lockedRequest->employee_id
                            ? Employee::where('employee_id', $lockedRequest->employee_id)->lockForUpdate()->first()
                            : null;

                        // إعادة التحقق من قواعد البيانات والتدرج قبل الاعتماد النهائي لجميع الجداول المدعومة
                        if (trim((string) $lockedRequest->target_table) !== '' && $employee) {
                            $valuesForValidation = is_array($lockedRequest->requested_values) ? $lockedRequest->requested_values : [];
                            foreach (['national_id', 'phone_number'] as $piiKey) {
                                if (isset($valuesForValidation[$piiKey]) && is_string($valuesForValidation[$piiKey])) {
                                    $valuesForValidation[$piiKey] = EncryptionAtRestService::decryptString($valuesForValidation[$piiKey], 'pii');
                                }
                            }
                            $payloadErrors = self::validateChangeRequestPayload(
                                $employee,
                                $lockedRequest->target_table,
                                $lockedRequest->target_record_id,
                                $valuesForValidation,
                                (string) $lockedRequest->change_category
                            );
                            if (! empty($payloadErrors)) {
                                throw new \RuntimeException(reset($payloadErrors));
                            }
                        }

                        // الاعتماد النهائي من مدير النظام → يُطبَّق على قاعدة البيانات
                        $applied = self::applyApprovedChanges($lockedRequest);
                        if (! $applied) {
                            throw new \RuntimeException('تعذر تطبيق التعديلات المعتمدة على السجلات بسبب تعارض مع قيود قاعدة البيانات؛ تم التراجع عن الاعتماد.');
                        }
                        if ($lockedRequest->request_type === 'accreditation' && $lockedRequest->employee_id) {
                            $activateUserId = is_array($lockedRequest->requested_values)
                                ? ($lockedRequest->requested_values['_activate_user_id'] ?? null)
                                : null;
                            if (is_string($activateUserId) && $activateUserId !== '') {
                                $pendingUser = AppUser::withoutGlobalScope(ActiveOnlyScope::class)
                                    ->where('user_id', $activateUserId)
                                    ->where('employee_id', $lockedRequest->employee_id)
                                    ->where('is_active', false)
                                    ->first();
                                if ($pendingUser) {
                                    $pendingUser->update(['is_active' => true]);
                                }
                            }
                        }
                    }
                } else {
                    // موافقة وسيطة → يتقدم الطلب للمرحلة التالية في التسلسل
                    $lockedRequest->update(['status' => 'in_review']);
                }
            }

            AuditLogService::log('CHANGE_REQUEST_APPROVAL', 'change_requests', $lockedRequest->request_id, null, [
                'action' => $action,
                'level' => $resolvedLevel,
                'approver' => $approver->username,
            ]);

            DB::afterCommit(function () {
                OperationalAlertService::clearSnapshotCache();
                StaffConstants::clearStatsCache();
            });

            return $approval;
        });
    }

    /**
     * عدد طلبات الاعتماد المفتوحة التي وصلت فعلياً إلى مرحلة هذا المستخدم
     * ضمن دوره وصلاحياته ونطاقه الجغرافي ونوع الكادر والجهة المختصة.
     */
    public static function pendingApprovalsCountForUser(?AppUser $user): int
    {
        if (! $user || ! $user->is_active) {
            return 0;
        }

        $actingLevel = self::actingApprovalLevel($user);
        if ($actingLevel === null) {
            return 0;
        }

        $openItems = self::getScopedQuery($user)
            ->with([
                'employee.unitAssignments',
                'employee.academicStaff',
                'employee.administrativeStaff',
                'employee.hourlyContractor',
                'requestedBy.roles.permissions',
                'requestedBy.directPermissions',
                'approvals',
            ])
            ->whereIn('status', ['pending', 'in_review'])
            ->get();

        if ($openItems->isEmpty()) {
            return 0;
        }

        $approverCandidates = self::activeApproverCandidates();
        $count = 0;
        foreach ($openItems as $cr) {
            if ((string) $cr->requested_by_user_id === (string) $user->user_id && ! $user->isSuperAdmin()) {
                continue;
            }
            if (! self::userCanAccessChangeRequestTarget($user, $cr)) {
                continue;
            }
            if (self::competentAuthorityError($user, $cr) !== null) {
                continue;
            }
            if (self::currentStage($cr, $approverCandidates) === $actingLevel) {
                $count++;
            }
        }

        return $count;
    }

    public static function applyApprovedChanges(ChangeRequest $changeRequest): bool
    {
        try {
            $table = (string) ($changeRequest->target_table ?? '');
            $rawData = is_array($changeRequest->requested_values) ? $changeRequest->requested_values : [];
            $data = $table !== '' ? StaffConstants::filterWorkflowValues($table, $rawData) : [];
            $employeeId = $changeRequest->employee_id;

            DB::transaction(function () use ($changeRequest, $table, $data, $rawData, $employeeId) {
                $appliedToTarget = false;

                if ($table === 'employees' && $employeeId && ! empty($rawData['_staged_photo']) && is_array($rawData['_staged_photo'])) {
                    $empForPhoto = Employee::findOrFail($employeeId);
                    DocumentStorageService::promoteStagedPhoto($empForPhoto, $rawData['_staged_photo']);
                    $appliedToTarget = true;
                }

                if (! empty($data)) {
                    switch ($table) {
                        case 'employees':
                            $employeeModel = Employee::findOrFail($employeeId);
                            $employeeModel->fill($data);
                            $employeeModel->save();
                            $appliedToTarget = true;
                            break;

                        case 'academic_staff':
                            AdministrativeStaff::where('employee_id', $employeeId)->delete();
                            HourlyContractor::where('employee_id', $employeeId)->delete();
                            AcademicStaff::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'administrative_staff':
                            AcademicStaff::where('employee_id', $employeeId)->delete();
                            HourlyContractor::where('employee_id', $employeeId)->delete();
                            AdministrativeStaff::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'hourly_contractors':
                            AcademicStaff::where('employee_id', $employeeId)->delete();
                            AdministrativeStaff::where('employee_id', $employeeId)->delete();
                            if (array_key_exists('job_classification', $data)) {
                                $data['job_classification'] = StaffConstants::normalizeHourlyClassification(
                                    is_scalar($data['job_classification']) ? (string) $data['job_classification'] : null
                                );
                            }
                            HourlyContractor::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'contractor_contracts':
                            $startDate = (string) ($data['contract_start_date'] ?? now()->toDateString());
                            $empForContract = Employee::findOrFail($employeeId);
                            $hourly = HourlyContractor::firstOrCreate(
                                ['employee_id' => $employeeId],
                                [
                                    'first_contract_date' => $startDate,
                                    'job_classification' => $empForContract->hourlyContractor?->job_classification ?? 'administrative',
                                ]
                            );
                            if (! empty($changeRequest->target_record_id)) {
                                ContractorContract::where('employee_id', $employeeId)
                                    ->where('contract_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                if (empty($data['contract_number'])) {
                                    $data['contract_number'] = ContractorContract::nextContractNumberForDate($startDate);
                                }
                                $hourly->syncPrimaryContract(array_merge([
                                    'contract_start_date' => $startDate,
                                ], $data));
                            }
                            $appliedToTarget = true;
                            break;

                        case 'documents':
                            $empForDoc = Employee::findOrFail($employeeId);
                            if (! empty($changeRequest->target_record_id)) {
                                $docRow = Document::where('employee_id', $employeeId)
                                    ->where('document_id', $changeRequest->target_record_id)
                                    ->firstOrFail();
                                $docRow->update($data);
                            } elseif (! empty($rawData['_staged_file']) && is_array($rawData['_staged_file'])) {
                                DocumentStorageService::promoteStagedDocument($empForDoc, $rawData['_staged_file'], $data);
                            } else {
                                throw new \RuntimeException('لا يوجد ملف مرفق أو وثيقة قائمة لتطبيق طلب الأرشفة.');
                            }
                            $appliedToTarget = true;
                            break;

                        case 'document_versions':
                            $docIdForVer = (string) ($data['document_id'] ?? $changeRequest->target_record_id ?? '');
                            $verIdToActivate = (string) ($data['document_version_id'] ?? '');
                            if ($docIdForVer === '') {
                                throw new \RuntimeException('بيانات الوثيقة غير مكتملة لاعتماد الطلب.');
                            }
                            $docForVer = Document::where('employee_id', $employeeId)
                                ->where('document_id', $docIdForVer)
                                ->lockForUpdate()
                                ->firstOrFail();

                            if (! empty($rawData['_staged_file']) && is_array($rawData['_staged_file'])) {
                                DocumentStorageService::promoteStagedVersion($docForVer, $rawData['_staged_file']);
                                $appliedToTarget = true;
                                break;
                            }

                            if ($verIdToActivate === '') {
                                throw new \RuntimeException('بيانات إصدار الوثيقة غير مكتملة لاعتماد الطلب.');
                            }
                            $verRow = DocumentVersion::where('document_id', $docIdForVer)
                                ->where('document_version_id', $verIdToActivate)
                                ->firstOrFail();
                            $maxVer = (int) DocumentVersion::where('document_id', $docIdForVer)->max('version_number');
                            if ((int) $verRow->version_number < $maxVer) {
                                $verRow->update(['version_number' => $maxVer + 1]);
                            }
                            $appliedToTarget = true;
                            break;

                        case 'employee_decisions':
                            $memberIds = collect($rawData['_employee_ids'] ?? [])
                                ->when(! empty($employeeId), fn ($c) => $c->prepend($employeeId))
                                ->filter()
                                ->unique()
                                ->values()
                                ->all();

                            if (! empty($changeRequest->target_record_id)) {
                                $decisionRow = EmployeeDecision::findOrFail($changeRequest->target_record_id);
                                $decisionRow->update($data);
                            } else {
                                $generated = EmployeeDecision::resolveNumbering(
                                    $data['decision_number'] ?? null,
                                    null,
                                    null,
                                    $data['issue_date'] ?? null
                                );
                                $decisionRow = EmployeeDecision::create([
                                    'decision_type_id' => $data['decision_type_id'],
                                    'decision_number' => $generated['decision_number'],
                                    'issue_date' => $data['issue_date'],
                                    'effective_start_date' => $data['effective_start_date'],
                                    'effective_end_date' => $data['effective_end_date'] ?? null,
                                    'is_valid' => array_key_exists('is_valid', $data) ? (bool) $data['is_valid'] : true,
                                    'statement' => $data['statement'] ?? null,
                                ]);
                            }

                            if (! empty($memberIds)) {
                                $syncData = [];
                                foreach ($memberIds as $idx => $mid) {
                                    $syncData[$mid] = ['is_primary' => $idx === 0];
                                }
                                $decisionRow->employees()->sync($syncData);
                            }

                            if (! empty($rawData['_existing_document_id']) && ! empty($memberIds)) {
                                Document::where('document_id', $rawData['_existing_document_id'])
                                    ->whereIn('employee_id', $memberIds)
                                    ->update(['decision_id' => $decisionRow->decision_id]);
                            }

                            if (! empty($rawData['_staged_file']) && is_array($rawData['_staged_file'])) {
                                $primaryEmp = ! empty($memberIds) ? Employee::find($memberIds[0]) : null;
                                if ($primaryEmp) {
                                    DocumentStorageService::promoteStagedDocument($primaryEmp, $rawData['_staged_file'], [
                                        'decision_id' => $decisionRow->decision_id,
                                        'document_title' => 'قرار إداري رقم '.$decisionRow->decision_number,
                                        'document_date' => $decisionRow->issue_date?->format('Y-m-d') ?? now()->toDateString(),
                                        'is_confidential' => false,
                                    ]);
                                }
                            }

                            $appliedToTarget = true;
                            break;

                        case 'employee_organizational_units':
                            unset($data['end_date']);
                            $unitIdVal = $data['organizational_unit_id'] ?? null;
                            $isPrimaryUnit = array_key_exists('is_primary_unit', $data) ? (bool) $data['is_primary_unit'] : true;
                            if ($isPrimaryUnit) {
                                EmployeeUnitAssignment::where('employee_id', $employeeId)
                                    ->where('is_primary_unit', true)
                                    ->update(['is_primary_unit' => false]);
                            }
                            if (! empty($unitIdVal)) {
                                $targetComposite = (string) ($rawData['_target_composite'] ?? $changeRequest->target_record_id ?? '');
                                $compositeParts = str_contains($targetComposite, '|') ? explode('|', $targetComposite, 2) : [];
                                $newStartDate = $data['start_date'] ?? ($compositeParts[1] ?? now()->toDateString());
                                if (count($compositeParts) === 2) {
                                    $updatedRows = EmployeeUnitAssignment::where('employee_id', $employeeId)
                                        ->where('organizational_unit_id', $compositeParts[0])
                                        ->where('start_date', $compositeParts[1])
                                        ->update([
                                            'organizational_unit_id' => $unitIdVal,
                                            'start_date' => $newStartDate,
                                            'is_primary_unit' => $isPrimaryUnit,
                                        ]);
                                    if ($updatedRows === 0) {
                                        EmployeeUnitAssignment::updateOrCreate([
                                            'employee_id' => $employeeId,
                                            'organizational_unit_id' => $unitIdVal,
                                            'start_date' => $newStartDate,
                                        ], [
                                            'is_primary_unit' => $isPrimaryUnit,
                                        ]);
                                    }
                                } else {
                                    EmployeeUnitAssignment::updateOrCreate([
                                        'employee_id' => $employeeId,
                                        'organizational_unit_id' => $unitIdVal,
                                        'start_date' => $newStartDate,
                                    ], [
                                        'is_primary_unit' => $isPrimaryUnit,
                                    ]);
                                }
                                $appliedToTarget = true;
                            }
                            break;

                        case 'academic_rank_histories':
                            $rankIdVal = $data['academic_rank_id'] ?? null;
                            if (AcademicStaff::where('employee_id', $employeeId)->exists() && ! empty($rankIdVal)) {
                                unset($data['is_current'], $data['end_date']);
                                $targetComposite = (string) ($rawData['_target_composite'] ?? $changeRequest->target_record_id ?? '');
                                $compositeParts = str_contains($targetComposite, '|') ? explode('|', $targetComposite, 2) : [];
                                $newStartDate = $data['start_date'] ?? ($compositeParts[1] ?? now()->toDateString());
                                $rankUpdatePayload = array_merge([
                                    'academic_rank_id' => $rankIdVal,
                                    'start_date' => $newStartDate,
                                ], array_key_exists('decision_id', $data) ? ['decision_id' => $data['decision_id']] : []);
                                if (count($compositeParts) === 2) {
                                    $updatedRows = AcademicRankHistory::where('employee_id', $employeeId)
                                        ->where('academic_rank_id', $compositeParts[0])
                                        ->where('start_date', $compositeParts[1])
                                        ->update($rankUpdatePayload);
                                    if ($updatedRows === 0) {
                                        AcademicRankHistory::updateOrCreate([
                                            'employee_id' => $employeeId,
                                            'academic_rank_id' => $rankIdVal,
                                            'start_date' => $newStartDate,
                                        ], array_filter([
                                            'decision_id' => $data['decision_id'] ?? null,
                                        ], static fn ($v) => $v !== null));
                                    }
                                } else {
                                    AcademicRankHistory::updateOrCreate([
                                        'employee_id' => $employeeId,
                                        'academic_rank_id' => $rankIdVal,
                                        'start_date' => $newStartDate,
                                    ], array_filter([
                                        'decision_id' => $data['decision_id'] ?? null,
                                    ], static fn ($v) => $v !== null));
                                }
                                $appliedToTarget = true;
                            }
                            break;

                        case 'employment_records':
                            $targetEmpForRec = Employee::find($employeeId);
                            if (! $targetEmpForRec || $targetEmpForRec->isHourly()) {
                                break;
                            }
                            if (! empty($changeRequest->target_record_id)) {
                                if (! empty($data['is_primary']) && empty($data['end_date'])) {
                                    EmploymentRecord::where('employee_id', $employeeId)
                                        ->where('employment_record_id', '!=', $changeRequest->target_record_id)
                                        ->where('is_primary', true)
                                        ->whereNull('end_date')
                                        ->update([
                                            'is_primary' => false,
                                            'end_date' => $data['start_date'] ?? now()->toDateString(),
                                        ]);
                                }
                                EmploymentRecord::where('employee_id', $employeeId)
                                    ->where('employment_record_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                $isPrimaryEmp = array_key_exists('is_primary', $data) ? (bool) $data['is_primary'] : true;
                                if ($isPrimaryEmp && empty($data['end_date'])) {
                                    EmploymentRecord::where('employee_id', $employeeId)
                                        ->where('is_primary', true)
                                        ->whereNull('end_date')
                                        ->update([
                                            'is_primary' => false,
                                            'end_date' => $data['start_date'] ?? now()->toDateString(),
                                        ]);
                                }
                                EmploymentRecord::create(array_merge([
                                    'employee_id' => $employeeId,
                                    'start_date' => now()->toDateString(),
                                ], $data, [
                                    'is_primary' => $isPrimaryEmp,
                                ]));
                            }
                            $appliedToTarget = true;
                            break;

                        case 'administrative_grade_histories':
                            $gradeIdVal = $data['job_grade_id'] ?? null;
                            if (AdministrativeStaff::where('employee_id', $employeeId)->exists() && ! empty($gradeIdVal)) {
                                unset($data['is_current'], $data['end_date']);
                                AdministrativeGradeHistory::updateOrCreate([
                                    'employee_id' => $employeeId,
                                    'job_grade_id' => $gradeIdVal,
                                    'start_date' => $data['start_date'] ?? now()->toDateString(),
                                ], array_filter([
                                    'decision_id' => $data['decision_id'] ?? null,
                                ], static fn ($v) => $v !== null));
                                $appliedToTarget = true;
                            }
                            break;

                        case 'employee_qualifications':
                            if (! empty($changeRequest->target_record_id)) {
                                EmployeeQualification::where('employee_id', $employeeId)
                                    ->where('qualification_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                EmployeeQualification::create(array_merge([
                                    'employee_id' => $employeeId,
                                ], $data));
                            }
                            $appliedToTarget = true;
                            break;
                    }
                }

                $changeRequest->update([
                    'status' => $appliedToTarget ? 'applied' : 'approved',
                ]);

                StaffConstants::clearStatsCache();

                AuditLogService::log('APPLY_CHANGE_REQUEST', 'change_requests', $changeRequest->request_id, null, [
                    'target_table' => $table,
                    'employee_id' => $employeeId,
                    'status' => $appliedToTarget ? 'applied' : 'approved',
                ]);
            });

            return true;
        } catch (\Throwable $e) {
            Log::error("فشل تطبيق التعديل المعتمد لطلب {$changeRequest->request_id}: ".$e->getMessage());

            return false;
        }
    }

    /**
     * مستويات الاعتماد المصرح بها للمستخدم حسب نطاقه وصلاحياته.
     *
     * @return list<string>
     */
}
