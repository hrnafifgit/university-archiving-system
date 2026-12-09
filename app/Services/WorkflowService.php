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
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Services\Concerns\ManagesApprovalChain;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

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

        if ($targetRecordId !== null && $targetRecordId !== '') {
            if ($table === '') {
                return ['target_table' => 'يجب تحديد الجدول المستهدف عند تمرير معرف سجل محدد.'];
            }
            if (! self::recordBelongsToEmployee($employee->employee_id, $table, $targetRecordId)) {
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
                array_key_exists('is_current', $filtered) ? (bool) $filtered['is_current'] : true,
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
                array_key_exists('is_current', $filtered) ? (bool) $filtered['is_current'] : true,
                ! empty($targetRecordId) ? (string) $targetRecordId : null
            );
            if ($gradeError !== null) {
                return ['requested_values' => $gradeError];
            }
        }

        if ($table === 'employee_qualifications' && ! empty($filtered['qualification_level_id']) && ! empty($filtered['degree_title'])) {
            $qualError = $careerService->validateQualificationRules(
                $employee,
                (int) $filtered['qualification_level_id'],
                (string) $filtered['degree_title'],
                ! empty($filtered['is_highest_qualification']),
                ! empty($targetRecordId) ? (string) $targetRecordId : null,
                $filtered['graduation_date'] ?? null,
                $filtered['award_date'] ?? null
            );
            if ($qualError !== null) {
                return ['requested_values' => $qualError];
            }
        }

        if ($table === 'employee_qualifications' && ! empty($filtered['dispatch_decision_id'])) {
            if (! DocumentStorageService::decisionBelongsToEmployee((string) $filtered['dispatch_decision_id'], (string) $employee->employee_id)) {
                return ['requested_values' => 'قرار الابتعاث المحدد لا يخص ملف الكادر المعني.'];
            }
        }

        if ($table === 'employment_records') {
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
                $filtered['end_date'] ?? null
            );
            if ($unitErr !== null) {
                return ['requested_values' => $unitErr];
            }
        }

        if ($table === 'payroll_records') {
            $payErr = $careerService->validatePayrollRules(
                $employee,
                $filtered['payroll_status_id'] ?? null,
                $filtered['job_grade_id'] ?? null
            );
            if ($payErr !== null) {
                return ['requested_values' => $payErr];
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
        return match ($table) {
            'employees' => $recordId === $employeeId && Employee::where('employee_id', $recordId)->exists(),
            'academic_staff' => $recordId === $employeeId && AcademicStaff::where('employee_id', $recordId)->exists(),
            'administrative_staff' => $recordId === $employeeId && AdministrativeStaff::where('employee_id', $recordId)->exists(),
            'hourly_contractors' => $recordId === $employeeId && HourlyContractor::where('employee_id', $recordId)->exists(),
            'contractor_contracts' => ContractorContract::where('employee_id', $employeeId)->where('contract_id', $recordId)->exists(),
            'employee_organizational_units' => EmployeeUnitAssignment::where('employee_id', $employeeId)->where('unit_assignment_id', $recordId)->exists(),
            'academic_rank_histories' => AcademicRankHistory::where('employee_id', $employeeId)->where('rank_history_id', $recordId)->exists(),
            'administrative_grade_histories' => AdministrativeGradeHistory::where('employee_id', $employeeId)->where('admin_grade_history_id', $recordId)->exists(),
            'employment_records' => EmploymentRecord::where('employee_id', $employeeId)->where('employment_record_id', $recordId)->exists(),
            'payroll_records' => PayrollRecord::where('employee_id', $employeeId)->where('payroll_id', $recordId)->exists(),
            'employee_qualifications' => EmployeeQualification::where('employee_id', $employeeId)->where('qualification_id', $recordId)->exists(),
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
                'place_of_birth' => 'nullable|string|max:180',
                'national_id' => [
                    'nullable',
                    'string',
                    'max:50',
                    function (string $attribute, mixed $value, \Closure $fail) use ($empId) {
                        $hash = EncryptionAtRestService::blindIndex((string) $value, 'pii');
                        if ($hash && Employee::where('national_id_hash', $hash)->where('employee_id', '!=', $empId)->exists()) {
                            $fail('الرقم الوطني مسجل مسبقاً لكادر آخر.');
                        }
                    },
                ],
                'phone_number' => 'nullable|string|max:40',
                'address' => 'nullable|string|max:255',
                'email' => 'nullable|email|max:180',
                'first_appointment_date' => 'nullable|date',
                'initial_appointing_entity' => 'nullable|string|max:220',
                'exact_specialization_id' => 'nullable|uuid|exists:specializations,specialization_id',
                'appointment_qual_level_id' => 'nullable|integer|exists:qualification_levels,qualification_level_id',
                'approval_status' => 'nullable|in:pending,under_review,approved,rejected',
                'notes' => 'nullable|string|max:2000',
            ],
            'academic_staff' => [
                'academic_appointment_date' => 'nullable|date',
                'is_department_head' => 'nullable|boolean',
            ],
            'administrative_staff' => [
                'admin_appointment_date' => 'nullable|date',
                'contract_type' => 'nullable|string|max:50',
            ],
            'hourly_contractors' => [
                'first_contract_date' => 'nullable|date',
                'job_classification' => 'nullable|in:academic,administrative,أكاديمي,إداري',
                'contract_start_date' => (
                    ! HourlyContractor::where('employee_id', $empId)->exists() ? 'required' : 'nullable'
                ).'|date',
                'contract_end_date' => 'nullable|date',
                'weekly_hours' => 'nullable|integer|min:1|max:168',
            ],
            'contractor_contracts' => [
                'contract_number' => 'nullable|string|max:60',
                'wage_system' => ($isNewRecord ? 'required' : 'sometimes|required').'|in:hourly,monthly',
                'approved_wage' => 'nullable|numeric|min:0|max:99999999',
                'weekly_hours' => 'nullable|integer|min:1|max:168',
                'contract_start_date' => ($isNewRecord ? 'required' : 'sometimes|required').'|date',
                'contract_end_date' => 'nullable|date|after_or_equal:contract_start_date',
                'notes' => 'nullable|string|max:1000',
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
                'end_date' => 'nullable|date',
                'is_current' => 'nullable|boolean',
            ],
            'employment_records' => [
                'employment_status_id' => 'nullable|integer|exists:employment_statuses,employment_status_id',
                'job_position_id' => 'nullable|integer|exists:job_positions,job_position_id',
                'job_title_id' => 'nullable|uuid|exists:job_titles,job_title_id',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'is_primary' => 'nullable|boolean',
                'notes' => 'nullable|string|max:2000',
            ],
            'administrative_grade_histories' => [
                'job_grade_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:job_grades,job_grade_id',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'is_current' => 'nullable|boolean',
            ],
            'payroll_records' => [
                'payroll_month' => 'nullable|string|max:20',
                'payroll_status_id' => 'nullable|integer|exists:payroll_statuses,payroll_status_id',
                'job_title_id' => 'nullable|uuid|exists:job_titles,job_title_id',
                'job_grade_id' => 'nullable|uuid|exists:job_grades,job_grade_id',
                'notes' => 'nullable|string|max:1000',
            ],
            'documents' => [
                'document_type_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|uuid|exists:document_types,document_type_id',
                'document_title' => ($isNewRecord ? 'required' : 'sometimes|required').'|string|max:250',
                'auto_link_number' => 'nullable|string|max:100',
                'document_date' => 'nullable|date',
                'qualification_id' => 'nullable|uuid|exists:employee_qualifications,qualification_id',
                'decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
                'contract_id' => 'nullable|uuid|exists:contractor_contracts,contract_id',
                'is_confidential' => 'nullable|boolean',
            ],
            'employee_qualifications' => [
                'qualification_level_id' => ($isNewRecord ? 'required' : 'sometimes|required').'|integer|exists:qualification_levels,qualification_level_id',
                'specialization_id' => 'nullable|uuid|exists:specializations,specialization_id',
                'university_id' => 'nullable|uuid|exists:universities,university_id',
                'country_id' => 'nullable|integer|exists:countries,country_id',
                'degree_title' => 'nullable|string|max:200',
                'grade_or_gpa' => 'nullable|string|max:100',
                'study_mode' => 'nullable|in:internal,external',
                'dispatch_decision_id' => 'nullable|uuid|exists:employee_decisions,decision_id',
                'graduation_date' => 'nullable|date',
                'award_date' => 'nullable|date',
                'is_highest_qualification' => 'nullable|boolean',
                'verification_status' => 'nullable|in:unknown,verified,pending,rejected',
            ],
            default => [],
        };
    }

    public static function deriveCompetentAuthority(
        Employee $employee,
        string $category,
        ?string $targetTable = null,
        ?string $requestType = null
    ): string {
        if (
            $targetTable === 'documents'
            || $category === 'document_upload'
            || $requestType === 'document_attachment'
        ) {
            return 'archive';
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
        Employee $employee,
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

        $resolvedAuthority = ($user->isSuperAdmin() && $competentAuthority !== null && $competentAuthority !== '')
            ? $competentAuthority
            : self::deriveCompetentAuthority($employee, $category, $targetTable, $requestType);

        return DB::transaction(function () use ($user, $employee, $category, $requestedValues, $targetTable, $targetRecordId, $oldValues, $notes, $requestType, $resolvedAuthority, $requestChannel) {
            // قفل صف الكادر لمنع سباق الطلبات المتزامنة (Double Submit) وإصدار طلبين متطابقين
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

            $encryptedOldValues = self::encryptPiiFields($oldValues);
            $encryptedRequestedValues = self::encryptPiiFields($requestedValues);

            $changeRequest = ChangeRequest::create([
                'employee_id' => $employee->employee_id,
                'requested_by_user_id' => $user->user_id,
                'request_type' => $requestType,
                'change_category' => $category,
                'competent_authority' => $resolvedAuthority,
                'request_channel' => $requestChannel,
                'target_table' => $targetTable,
                'target_record_id' => $targetRecordId,
                'old_values' => $encryptedOldValues,
                'requested_values' => $encryptedRequestedValues,
                'status' => 'pending',
                'notes' => $notes,
                'submitted_at' => now(),
            ]);

            AuditLogService::log('SUBMIT_CHANGE_REQUEST', 'change_requests', $changeRequest->request_id, null, [
                'request_type' => $requestType,
                'competent_authority' => $resolvedAuthority,
                'request_channel' => $requestChannel,
                'category' => $category,
                'employee_id' => $employee->employee_id,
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
            ->where('change_category', $category)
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

        return DB::transaction(function () use ($changeRequest, $approver, $action, $resolvedLevel, $notes, $signature) {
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
                'digital_signature' => $signature ?: $approver->username,
                'notes' => $notes,
                'acted_at' => now(),
            ]);

            if ($action === 'rejected') {
                // الرفض من أي مستوى يوقف المسار نهائياً
                $lockedRequest->update([
                    'status' => 'rejected',
                    'rejection_reason' => $notes,
                    'resolved_at' => now(),
                ]);
                if ($lockedRequest->request_type === 'accreditation') {
                    Employee::where('employee_id', $lockedRequest->employee_id)
                        ->update(['approval_status' => 'rejected']);
                }
                if (is_array($lockedRequest->requested_values) && ! empty($lockedRequest->requested_values['_staged_file'])) {
                    DocumentStorageService::deleteStagedWorkflowDocument($lockedRequest->requested_values['_staged_file']);
                }
            } elseif ($action === 'approved') {
                if ($resolvedLevel === 'system') {
                    // قفل صف الكادر لمنع تضارب وتكدس الاعتمادات المتزامنة لطلبات مختلفة لنفس الموظف
                    $employee = Employee::where('employee_id', $lockedRequest->employee_id)
                        ->lockForUpdate()
                        ->first();

                    // إعادة التحقق من قواعد البيانات والتدرج قبل الاعتماد النهائي لجميع الجداول المدعومة
                    if (trim((string) $lockedRequest->target_table) !== '') {
                        if ($employee) {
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
                    }

                    // الاعتماد النهائي من مدير النظام → يُطبَّق على قاعدة البيانات
                    $applied = self::applyApprovedChanges($lockedRequest);
                    if (! $applied) {
                        throw new \RuntimeException('تعذر تطبيق التعديلات المعتمدة على السجلات بسبب تعارض مع قيود قاعدة البيانات؛ تم التراجع عن الاعتماد.');
                    }
                    if ($lockedRequest->request_type === 'accreditation') {
                        Employee::where('employee_id', $lockedRequest->employee_id)
                            ->update([
                                'approval_status' => 'approved',
                                'is_active_record' => true,
                            ]);

                        AppUser::where('employee_id', $lockedRequest->employee_id)
                            ->where('is_active', false)
                            ->get()
                            ->each(function (AppUser $linkedUser): void {
                                $linkedUser->update(['is_active' => true]);
                            });
                    }
                } else {
                    // موافقة وسيطة → يتقدم الطلب للمرحلة التالية في التسلسل
                    $lockedRequest->update(['status' => 'in_review']);
                    if ($lockedRequest->request_type === 'accreditation') {
                        Employee::where('employee_id', $lockedRequest->employee_id)
                            ->update(['approval_status' => 'under_review']);
                    }
                }
            } elseif ($action === 'revision_requested') {
                // إعادة للمراجعة → يبقى الطلب مفتوحاً وتُصفَّر المراحل
                $lockedRequest->update([
                    'status' => 'in_review',
                    'notes' => $notes ?: $lockedRequest->notes,
                ]);
                if ($lockedRequest->request_type === 'accreditation') {
                    Employee::where('employee_id', $lockedRequest->employee_id)
                        ->update(['approval_status' => 'under_review']);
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

    public static function applyApprovedChanges(ChangeRequest $changeRequest): bool
    {
        try {
            $table = (string) ($changeRequest->target_table ?? '');
            $rawData = is_array($changeRequest->requested_values) ? $changeRequest->requested_values : [];
            $data = $table !== '' ? StaffConstants::filterWorkflowValues($table, $rawData) : [];
            $employeeId = $changeRequest->employee_id;

            DB::transaction(function () use ($changeRequest, $table, $data, $rawData, $employeeId) {
                $appliedToTarget = false;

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
                                    'wage_system' => 'hourly',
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

                        case 'employee_organizational_units':
                            if (! empty($changeRequest->target_record_id)) {
                                if (! empty($data['is_primary_unit']) && empty($data['end_date'])) {
                                    EmployeeUnitAssignment::where('employee_id', $employeeId)
                                        ->where('unit_assignment_id', '!=', $changeRequest->target_record_id)
                                        ->where('is_primary_unit', true)
                                        ->whereNull('end_date')
                                        ->update([
                                            'is_primary_unit' => false,
                                            'end_date' => $data['start_date'] ?? now()->toDateString(),
                                        ]);
                                }
                                EmployeeUnitAssignment::where('employee_id', $employeeId)
                                    ->where('unit_assignment_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                $isPrimaryUnit = array_key_exists('is_primary_unit', $data) ? (bool) $data['is_primary_unit'] : true;
                                if ($isPrimaryUnit && empty($data['end_date'])) {
                                    EmployeeUnitAssignment::where('employee_id', $employeeId)
                                        ->where('is_primary_unit', true)
                                        ->whereNull('end_date')
                                        ->update([
                                            'is_primary_unit' => false,
                                            'end_date' => $data['start_date'] ?? now()->toDateString(),
                                        ]);
                                }
                                EmployeeUnitAssignment::create(array_merge([
                                    'employee_id' => $employeeId,
                                    'start_date' => now()->toDateString(),
                                ], $data, [
                                    'is_primary_unit' => $isPrimaryUnit,
                                ]));
                            }
                            $appliedToTarget = true;
                            break;

                        case 'academic_rank_histories':
                            if (AcademicStaff::where('employee_id', $employeeId)->exists()) {
                                if (! empty($changeRequest->target_record_id)) {
                                    if (! empty($data['is_current']) && empty($data['end_date'])) {
                                        AcademicRankHistory::where('employee_id', $employeeId)
                                            ->where('rank_history_id', '!=', $changeRequest->target_record_id)
                                            ->where('is_current', true)
                                            ->whereNull('end_date')
                                            ->update([
                                                'end_date' => $data['start_date'] ?? now()->toDateString(),
                                                'is_current' => false,
                                            ]);
                                    }
                                    AcademicRankHistory::where('employee_id', $employeeId)
                                        ->where('rank_history_id', $changeRequest->target_record_id)
                                        ->update($data);
                                } else {
                                    $isCurrentRank = array_key_exists('is_current', $data) ? (bool) $data['is_current'] : true;
                                    if ($isCurrentRank && empty($data['end_date'])) {
                                        AcademicRankHistory::where('employee_id', $employeeId)
                                            ->where('is_current', true)
                                            ->whereNull('end_date')
                                            ->update([
                                                'end_date' => $data['start_date'] ?? now()->toDateString(),
                                                'is_current' => false,
                                            ]);
                                    }
                                    AcademicRankHistory::create(array_merge([
                                        'employee_id' => $employeeId,
                                        'start_date' => now()->toDateString(),
                                    ], $data, [
                                        'is_current' => $isCurrentRank,
                                    ]));
                                }
                                $appliedToTarget = true;
                            }
                            break;

                        case 'employment_records':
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
                            Employee::find($employeeId)?->syncDerivedActiveFlag();
                            $appliedToTarget = true;
                            break;

                        case 'administrative_grade_histories':
                            if (AdministrativeStaff::where('employee_id', $employeeId)->exists()) {
                                if (! empty($changeRequest->target_record_id)) {
                                    if (! empty($data['is_current']) && empty($data['end_date'])) {
                                        AdministrativeGradeHistory::where('employee_id', $employeeId)
                                            ->where('admin_grade_history_id', '!=', $changeRequest->target_record_id)
                                            ->where('is_current', true)
                                            ->whereNull('end_date')
                                            ->update([
                                                'end_date' => $data['start_date'] ?? now()->toDateString(),
                                                'is_current' => false,
                                            ]);
                                    }
                                    AdministrativeGradeHistory::where('employee_id', $employeeId)
                                        ->where('admin_grade_history_id', $changeRequest->target_record_id)
                                        ->update($data);
                                } else {
                                    $isCurrentGrade = array_key_exists('is_current', $data) ? (bool) $data['is_current'] : true;
                                    if ($isCurrentGrade && empty($data['end_date'])) {
                                        AdministrativeGradeHistory::where('employee_id', $employeeId)
                                            ->where('is_current', true)
                                            ->whereNull('end_date')
                                            ->update([
                                                'end_date' => $data['start_date'] ?? now()->toDateString(),
                                                'is_current' => false,
                                            ]);
                                    }
                                    AdministrativeGradeHistory::create(array_merge([
                                        'employee_id' => $employeeId,
                                        'start_date' => now()->toDateString(),
                                    ], $data, [
                                        'is_current' => $isCurrentGrade,
                                    ]));
                                }
                                $appliedToTarget = true;
                            }
                            break;

                        case 'payroll_records':
                            if (! empty($changeRequest->target_record_id)) {
                                PayrollRecord::where('employee_id', $employeeId)
                                    ->where('payroll_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                PayrollRecord::create(array_merge([
                                    'employee_id' => $employeeId,
                                    'payroll_month' => now()->format('Y-m'),
                                ], $data));
                            }
                            $appliedToTarget = true;
                            break;

                        case 'employee_qualifications':
                            if (! empty($data['is_highest_qualification'])) {
                                $qualQuery = EmployeeQualification::where('employee_id', $employeeId);
                                if (! empty($changeRequest->target_record_id)) {
                                    $qualQuery->where('qualification_id', '!=', $changeRequest->target_record_id);
                                }
                                $qualQuery->update(['is_highest_qualification' => false]);
                            }
                            if (! empty($changeRequest->target_record_id)) {
                                EmployeeQualification::where('employee_id', $employeeId)
                                    ->where('qualification_id', $changeRequest->target_record_id)
                                    ->update($data);
                            } else {
                                EmployeeQualification::create(array_merge([
                                    'employee_id' => $employeeId,
                                    'created_at' => now(),
                                ], $data));
                            }
                            $appliedToTarget = true;
                            break;
                    }
                }

                $changeRequest->update([
                    'status' => $appliedToTarget ? 'applied' : 'approved',
                    'resolved_at' => now(),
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
