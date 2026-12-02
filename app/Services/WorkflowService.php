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
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\HourlyContractor;
use App\Models\PayrollRecord;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WorkflowService
{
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
                ! empty($targetRecordId) ? (string) $targetRecordId : null
            );
            if ($qualError !== null) {
                return ['requested_values' => $qualError];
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
                'job_classification' => 'nullable|in:أكاديمي,إداري,فني,academic,administrative,technical',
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
        ?string $targetTable = null
    ): string {
        if (
            in_array($targetTable, ['hourly_contractors', 'contractor_contracts'], true)
            || $category === 'hourly_data'
            || ($employee->isHourly() && ! $employee->isAcademic())
        ) {
            return 'hr';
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

        if ($employee->isAcademic()) {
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
            : self::deriveCompetentAuthority($employee, $category, $targetTable);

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
        // يُحدَّد مستوى الاعتماد تلقائياً من صلاحية المعتمد إذا لم يُمرَّر صراحةً
        $resolvedLevel = $level ?? self::actingApprovalLevel($approver) ?? 'system';

        if ($err = self::validateProcessAction($approver, $changeRequest, $action, $resolvedLevel)) {
            throw new \RuntimeException($err['message']);
        }

        return DB::transaction(function () use ($changeRequest, $approver, $action, $resolvedLevel, $notes, $signature) {
            $approval = ChangeRequestApproval::create([
                'request_id' => $changeRequest->request_id,
                'approver_user_id' => $approver->user_id,
                'approval_level' => $resolvedLevel,
                'action' => $action,
                'digital_signature' => $signature ?: $approver->username,
                'notes' => $notes,
                'acted_at' => now(),
            ]);

            if ($action === 'rejected') {
                // الرفض من أي مستوى يوقف المسار نهائياً
                $changeRequest->update([
                    'status' => 'rejected',
                    'rejection_reason' => $notes,
                    'resolved_at' => now(),
                ]);
                if ($changeRequest->request_type === 'accreditation') {
                    Employee::where('employee_id', $changeRequest->employee_id)
                        ->update(['approval_status' => 'rejected']);
                }
            } elseif ($action === 'approved') {
                if ($resolvedLevel === 'system') {
                    // إعادة التحقق من قواعد التدرج الوظيفي/العلمي قبل الاعتماد النهائي
                    if (in_array((string) $changeRequest->target_table, ['academic_rank_histories', 'administrative_grade_histories', 'employee_qualifications'], true)) {
                        $employee = $changeRequest->employee ?? Employee::find($changeRequest->employee_id);
                        if ($employee) {
                            $payloadErrors = self::validateChangeRequestPayload(
                                $employee,
                                $changeRequest->target_table,
                                $changeRequest->target_record_id,
                                is_array($changeRequest->requested_values) ? $changeRequest->requested_values : [],
                                (string) $changeRequest->change_category
                            );
                            if (! empty($payloadErrors)) {
                                throw new \RuntimeException(reset($payloadErrors));
                            }
                        }
                    }

                    // الاعتماد النهائي من مدير النظام → يُطبَّق على قاعدة البيانات
                    $applied = self::applyApprovedChanges($changeRequest);
                    if (! $applied) {
                        throw new \RuntimeException('تعذر تطبيق التعديلات المعتمدة على السجلات بسبب تعارض مع قيود قاعدة البيانات؛ تم التراجع عن الاعتماد.');
                    }
                    if ($changeRequest->request_type === 'accreditation') {
                        Employee::where('employee_id', $changeRequest->employee_id)
                            ->update([
                                'approval_status' => 'approved',
                                'is_active_record' => true,
                            ]);

                        AppUser::where('employee_id', $changeRequest->employee_id)
                            ->where('is_active', false)
                            ->get()
                            ->each(function (AppUser $linkedUser): void {
                                $linkedUser->update(['is_active' => true]);
                            });
                    }
                } else {
                    // موافقة وسيطة → يتقدم الطلب للمرحلة التالية في التسلسل
                    $changeRequest->update(['status' => 'in_review']);
                    if ($changeRequest->request_type === 'accreditation') {
                        Employee::where('employee_id', $changeRequest->employee_id)
                            ->update(['approval_status' => 'under_review']);
                    }
                }
            } elseif ($action === 'revision_requested') {
                // إعادة للمراجعة → يبقى الطلب مفتوحاً وتُصفَّر المراحل
                $changeRequest->update([
                    'status' => 'in_review',
                    'notes' => $notes ?: $changeRequest->notes,
                ]);
                if ($changeRequest->request_type === 'accreditation') {
                    Employee::where('employee_id', $changeRequest->employee_id)
                        ->update(['approval_status' => 'under_review']);
                }
            }

            AuditLogService::log('CHANGE_REQUEST_APPROVAL', 'change_requests', $changeRequest->request_id, null, [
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

            DB::transaction(function () use ($changeRequest, $table, $data, $employeeId) {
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
                            AcademicStaff::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'administrative_staff':
                            AdministrativeStaff::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'hourly_contractors':
                            HourlyContractor::updateOrCreate(['employee_id' => $employeeId], $data);
                            $appliedToTarget = true;
                            break;

                        case 'contractor_contracts':
                            $startDate = (string) ($data['contract_start_date'] ?? now()->toDateString());
                            $hourly = HourlyContractor::firstOrCreate(
                                ['employee_id' => $employeeId],
                                [
                                    'first_contract_date' => $startDate,
                                    'contract_start_date' => $startDate,
                                    'contract_end_date' => $data['contract_end_date'] ?? null,
                                    'weekly_hours' => $data['weekly_hours'] ?? null,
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
    public static function allowedApprovalLevels(AppUser $user): array
    {
        if ($user->isSuperAdmin()) {
            return ['dept', 'faculty', 'university', 'system'];
        }

        if (! $user->hasPermission('change_requests.approve')) {
            return [];
        }

        return match (true) {
            $user->isUniversityAdmin() || $user->scope_level === 'university' => ['dept', 'faculty', 'university'],
            $user->scope_level === 'department' => ['dept'],
            $user->isFacultyAdmin() => ['dept', 'faculty'],
            $user->isDeptAdmin() => ['dept'],
            default => [],
        };
    }

    /**
     * المستوى التنفيذي المباشر الذي يمثّله المستخدم في تسلسل الموافقات.
     */
    public static function actingApprovalLevel(AppUser $user): ?string
    {
        if ($user->isSuperAdmin()) {
            return 'system';
        }

        if (! $user->hasPermission('change_requests.approve')) {
            return null;
        }

        return match (true) {
            $user->scope_level === 'department' => 'dept',
            $user->scope_level === 'faculty' => 'faculty',
            $user->scope_level === 'university' || $user->isUniversityAdmin() => 'university',
            $user->isFacultyAdmin() => 'faculty',
            $user->isDeptAdmin() => 'dept',
            default => null,
        };
    }

    public static function levelLabel(string $level, ?string $authority = null): string
    {
        if ($level === 'university' && $authority) {
            return match ($authority) {
                'hr' => 'الموارد البشرية',
                'academic_affairs' => 'الشؤون الأكاديمية',
                'legal_affairs' => 'الشؤون القانونية',
                default => self::LEVEL_LABELS_AR['university'],
            };
        }

        return self::LEVEL_LABELS_AR[$level] ?? $level;
    }

    public static function competentAuthorityError(AppUser $user, ChangeRequest $changeRequest): ?string
    {
        if ($user->isSuperAdmin() || empty($changeRequest->competent_authority)) {
            return null;
        }

        if ($user->hasRole('HR_MANAGER') && $changeRequest->competent_authority !== 'hr') {
            return 'هذا الطلب موجّه إلى جهة مختصة أخرى غير الموارد البشرية.';
        }

        if ($user->hasRole('ACADEMIC_AFFAIRS_MANAGER') && $changeRequest->competent_authority !== 'academic_affairs') {
            return 'هذا الطلب موجّه إلى جهة مختصة أخرى غير الشؤون الأكاديمية.';
        }

        if ($user->hasRole('LEGAL_AFFAIRS') && $changeRequest->competent_authority !== 'legal_affairs') {
            return 'هذا الطلب موجّه إلى جهة مختصة أخرى غير الشؤون القانونية.';
        }

        if ($changeRequest->competent_authority === 'system_admin' && ($user->scope_level === 'university' || $user->isUniversityAdmin())) {
            return 'هذا الطلب موجّه إلى إدارة النظام للاعتماد المباشر.';
        }

        return null;
    }

    /**
     * جلب قائمة المرشحين النشطين للموافقات الوسيطة دفعة واحدة لتفادي استعلامات متكررة.
     *
     * @return Collection<int, AppUser>
     */
    public static function activeApproverCandidates(): Collection
    {
        $req = app()->bound('request') ? request() : null;
        if ($req && $req->attributes->has('_uas_active_approvers')) {
            $cached = $req->attributes->get('_uas_active_approvers');
            if ($cached instanceof Collection) {
                return $cached;
            }
        }

        $candidates = AppUser::with(['roles.permissions', 'directPermissions', 'scopeUnit'])
            ->where('is_active', true)
            ->whereIn('scope_level', ['department', 'faculty', 'university'])
            ->get()
            ->filter(fn (AppUser $u) => $u->hasPermission('change_requests.approve'))
            ->values();

        if ($req) {
            $req->attributes->set('_uas_active_approvers', $candidates);
        }

        return $candidates;
    }

    /**
     * تحديد ما إذا كان هناك معتمد فعلي متاح عند مرحلة محددة لهذا الطلب (غير مقدم الطلب).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function hasEligibleApproverAtLevel(
        ChangeRequest $cr,
        string $level,
        ?Collection $candidates = null
    ): bool {
        $employee = $cr->employee;
        if (! $employee) {
            return false;
        }

        $scopeMap = [
            'dept' => 'department',
            'faculty' => 'faculty',
            'university' => 'university',
        ];
        if (! isset($scopeMap[$level])) {
            return false;
        }

        $pool = $candidates ?? self::activeApproverCandidates();

        foreach ($pool as $candidate) {
            if ($candidate->user_id === $cr->requested_by_user_id) {
                continue;
            }
            if (self::actingApprovalLevel($candidate) !== $level) {
                continue;
            }
            if (! $candidate->canAccessEmployee($employee)) {
                continue;
            }
            if (self::competentAuthorityError($candidate, $cr) !== null) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * سلسلة مراحل الاعتماد المتسلسلة المطلوبة لهذا الطلب حتى يصل إلى مدير النظام (system).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     * @return list<string>
     */
    public static function approvalChainFor(ChangeRequest $cr, ?Collection $candidates = null): array
    {
        $cr->loadMissing(['employee.unitAssignments', 'requestedBy.roles.permissions', 'approvals']);
        $requester = $cr->requestedBy;
        $reqScope = $requester?->scope_level ?? 'faculty';
        $reqCanApprove = $requester
            ? ($requester->hasPermission('change_requests.approve') && ! $requester->isSelfOnly())
            : false;

        $recordedLevels = $cr->approvals->pluck('approval_level')->unique()->all();
        $pool = $candidates ?? self::activeApproverCandidates();
        $chain = [];

        $includeDept = in_array('dept', $recordedLevels, true)
            || (($reqScope === 'self' || ($reqScope === 'department' && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'dept', $pool));
        if ($includeDept) {
            $chain[] = 'dept';
        }

        $includeFaculty = in_array('faculty', $recordedLevels, true)
            || ((in_array($reqScope, ['self', 'department'], true) || ($reqScope === 'faculty' && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'faculty', $pool));
        if ($includeFaculty) {
            $chain[] = 'faculty';
        }

        $includeUniversity = in_array('university', $recordedLevels, true)
            || ((in_array($reqScope, ['self', 'department', 'faculty'], true) || ($reqScope === 'university' && ! $reqCanApprove))
                && self::hasEligibleApproverAtLevel($cr, 'university', $pool));
        if ($includeUniversity) {
            $chain[] = 'university';
        }

        // مدير النظام (system) هو المحطة النهائية الإلزامية لجميع الطلبات
        $chain[] = 'system';

        return array_values(array_unique($chain));
    }

    /**
     * قائمة المراحل المنجزة ضمن الجولة الحالية (تُعاد عند طلب مراجعة/إعادة).
     *
     * @return list<string>
     */
    public static function completedStagesInCurrentRound(ChangeRequest $cr): array
    {
        $cr->loadMissing('approvals');
        $completed = [];

        foreach ($cr->approvals->sortBy('acted_at') as $app) {
            if ($app->action === 'revision_requested') {
                $completed = [];

                continue;
            }
            if (in_array($app->action, ['approved', 'forwarded'], true) && ! in_array($app->approval_level, $completed, true)) {
                $completed[] = $app->approval_level;
            }
        }

        return $completed;
    }

    /**
     * المرحلة الحالية التي ينتظر عندها الطلب الإجراء التالي (أو null إذا أُغلق).
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function currentStage(ChangeRequest $cr, ?Collection $candidates = null): ?string
    {
        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return null;
        }

        $chain = self::approvalChainFor($cr, $candidates);
        $completed = self::completedStagesInCurrentRound($cr);

        foreach ($chain as $stage) {
            if (! in_array($stage, $completed, true)) {
                return $stage;
            }
        }

        return 'system';
    }

    /**
     * التحقق مما إذا كان الطلب حالياً في مرحلة اعتماد تخص هذا المستخدم تحديداً.
     *
     * @param  Collection<int, AppUser>|null  $candidates
     */
    public static function isWaitingForUser(ChangeRequest $cr, AppUser $user, ?Collection $candidates = null): bool
    {
        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return false;
        }

        if ($cr->requested_by_user_id === $user->user_id && ! $user->isSuperAdmin()) {
            return false;
        }

        $actingLevel = self::actingApprovalLevel($user);
        if (! $actingLevel) {
            return false;
        }

        if (! $cr->employee || ! $user->canAccessEmployee($cr->employee)) {
            return false;
        }

        if (self::competentAuthorityError($user, $cr) !== null) {
            return false;
        }

        return self::currentStage($cr, $candidates) === $actingLevel;
    }

    /**
     * التحقق الشامل من جواز تنفيذ إجراء اعتماد على الطلب وفق التسلسل والصلاحية والجهة المختصة.
     * المستوى ($level) يُحدَّد تلقائياً من actingApprovalLevel() ولا يُقبَل من المستخدم مباشرةً
     * إلا للتأكيد (يجب أن يتطابق مع المرحلة الحالية).
     *
     * @return array{code: int, message: string}|null
     */
    public static function validateProcessAction(
        AppUser $user,
        ChangeRequest $cr,
        string $action,
        string $level
    ): ?array {
        if (! $cr->employee || ! $user->canAccessEmployee($cr->employee)) {
            return ['code' => 403, 'message' => 'غير مصرح لك بمعالجة طلب تعديل خارج نطاق وحدتك الإدارية.'];
        }

        if (in_array($cr->status, ['applied', 'approved', 'rejected'], true)) {
            return ['code' => 422, 'message' => 'تمت معالجة هذا الطلب وإغلاقه مسبقاً ولا يمكن تعديل حالته.'];
        }

        if ($cr->requested_by_user_id === $user->user_id && ! $user->isSuperAdmin()) {
            return ['code' => 403, 'message' => 'لا يحق لمقدم الطلب اعتماده بنفسه منعاً لتضارب المصالح.'];
        }

        if ($cr->employee_id && $user->employee_id && (string) $cr->employee_id === (string) $user->employee_id && ! $user->isSuperAdmin()) {
            return ['code' => 403, 'message' => 'لا يحق لك اعتماد أو معالجة طلب يخص ملفك الوظيفي الشخصي.'];
        }

        if ($authError = self::competentAuthorityError($user, $cr)) {
            return ['code' => 403, 'message' => $authError];
        }

        // المستوى الفعلي للمستخدم في التسلسل (يُحدَّد من صلاحياته، لا من مدخل المستخدم)
        $actingLevel = self::actingApprovalLevel($user);
        $currentStage = self::currentStage($cr);

        if (! $actingLevel || ! $currentStage) {
            return ['code' => 403, 'message' => 'لا تملك صلاحية اعتماد الطلبات في هذه المرحلة.'];
        }

        // السماح لمدير النظام بالرفض من أي مرحلة
        $isSuperAdminOverride = $user->isSuperAdmin() && in_array($action, ['rejected', 'revision_requested'], true);

        if (! $isSuperAdminOverride) {
            // يجب أن يكون المستخدم في المرحلة الصحيحة
            if ($actingLevel !== $currentStage) {
                $stageLabel = self::levelLabel($currentStage, $cr->competent_authority);

                return [
                    'code' => 422,
                    'message' => "لا يمكن تنفيذ الإجراء؛ الطلب حالياً بانتظار موافقة: {$stageLabel}.",
                ];
            }
        }

        return null;
    }

    /**
     * استخراج مستوى الاعتماد الصحيح لمستخدم بحسب دوره في التسلسل.
     * يُستخدَم لتحديد الـ level تلقائياً عند معالجة الطلب.
     */
    public static function resolveApprovalLevel(AppUser $user): ?string
    {
        return self::actingApprovalLevel($user);
    }

    public static function resubmitChangeRequest(
        ChangeRequest $changeRequest,
        AppUser $user,
        array $requestedValues,
        ?string $notes = null
    ): ChangeRequest {
        if ($changeRequest->requested_by_user_id !== $user->user_id && ! $user->isSuperAdmin()) {
            throw new \RuntimeException('لا يملك حق تعديل وإعادة إرسال الطلب إلا مقدم الطلب أو مدير النظام.');
        }

        if (! in_array($changeRequest->status, ['pending', 'in_review'], true)) {
            throw new \RuntimeException('لا يمكن تعديل طلب مغلق أو معتمد.');
        }

        $latestApproval = $changeRequest->approvals()->latest('acted_at')->first();
        if (! $latestApproval || $latestApproval->action !== 'revision_requested') {
            throw new \RuntimeException('يمكن تعديل الطلب وإعادة إرساله فقط عند إعادته للمراجعة (revision_requested).');
        }

        $table = trim((string) ($changeRequest->target_table ?? ''));
        $filteredValues = self::filterResubmitValues($changeRequest, $requestedValues);

        if (empty($filteredValues)) {
            throw new \RuntimeException('لا توجد حقول صالحة أو مسموحة للتعديل في الطلب.');
        }

        $encryptedValues = self::encryptPiiFields($filteredValues) ?? [];

        $changeRequest->update([
            'requested_values' => $encryptedValues,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $changeRequest->notes,
            'submitted_at' => now(),
        ]);

        AuditLogService::log('RESUBMIT_CHANGE_REQUEST', 'change_requests', $changeRequest->request_id, null, [
            'requested_by' => $user->username,
            'target_table' => $table !== '' ? $table : null,
            'updated_fields' => array_keys($filteredValues),
        ]);

        DB::afterCommit(function () {
            OperationalAlertService::clearSnapshotCache();
            StaffConstants::clearStatsCache();
        });

        return $changeRequest->fresh();
    }

    /**
     * تصفية الحقول المعاد إرسالها وفق الجدول المستهدف أو الفئة المعتمدة مع حظر الحقول غير المصرح بها والقيم المركبة.
     *
     * @param  array<string, mixed>  $requestedValues
     * @return array<string, scalar|null>
     */
    private static function filterResubmitValues(ChangeRequest $changeRequest, array $requestedValues): array
    {
        $table = trim((string) ($changeRequest->target_table ?? ''));

        if ($table !== '') {
            $filtered = StaffConstants::filterWorkflowValues($table, $requestedValues);
        } else {
            $category = (string) $changeRequest->change_category;
            $allowedKeys = match ($category) {
                'personal_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employees'],
                'academic_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['academic_staff'],
                'admin_data' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['administrative_staff'],
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['administrative_grade_histories']
                ))),
                'hourly_data' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['hourly_contractors'],
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['contractor_contracts']
                ))),
                'unit_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employee_organizational_units'],
                'rank_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['academic_rank_histories'],
                'employment_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employment_records'],
                'payroll_data' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['payroll_records'],
                'qualification' => StaffConstants::WORKFLOW_ALLOWED_FIELDS['employee_qualifications'],
                'document_upload' => [
                    'document_type_id',
                    'document_title',
                    'auto_link_number',
                    'document_date',
                    'is_confidential',
                    'qualification_id',
                    'decision_id',
                    'notes',
                ],
                'other' => array_values(array_unique(array_merge(
                    StaffConstants::WORKFLOW_ALLOWED_FIELDS['employees'],
                    ['reason', 'summary', 'details', 'document_title']
                ))),
                default => [],
            };

            $filtered = array_intersect_key($requestedValues, array_flip($allowedKeys));
            if (array_key_exists('gender', $filtered)) {
                $normalizedGender = StaffConstants::normalizeGender(is_scalar($filtered['gender']) ? (string) $filtered['gender'] : null);
                if ($normalizedGender !== null) {
                    $filtered['gender'] = $normalizedGender;
                } else {
                    unset($filtered['gender']);
                }
            }
        }

        return array_filter(
            $filtered,
            static fn (mixed $value): bool => $value === null || is_scalar($value)
        );
    }

    public static function getScopedQuery(AppUser $user): Builder
    {
        $query = ChangeRequest::with([
            'employee.currentUnitAssignment.organizationalUnit.parent',
            'employee.latestUnitAssignment.organizationalUnit.parent',
            'employee.unitAssignments',
            'employee.academicStaff',
            'employee.administrativeStaff',
            'employee.hourlyContractor',
            'employee.employmentRecords.employmentStatus',
            'employee.payrollRecords.payrollStatus',
            'requestedBy.employee',
            'requestedBy.roles.permissions',
            'requestedBy.directPermissions',
            'requestedBy.scopeUnit',
            'approvals.approver.employee',
            'approvals.approver.roles',
        ]);

        if ($user->isSelfOnly()) {
            return $query->where(function (Builder $q) use ($user) {
                $q->where('requested_by_user_id', $user->user_id);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        return $query->visibleTo($user);
    }
}
