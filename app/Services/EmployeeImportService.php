<?php

namespace App\Services;

use App\Events\Realtime\ChangeRequestChanged;
use App\Events\Realtime\DashboardMetricsInvalidated;
use App\Events\Realtime\EmployeeDirectoryChanged;
use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppointingAuthority;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRecord;
use App\Models\PayrollStatus;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * خدمة التحقق والمعاينة المسبقة والاستيراد الذري لملفات كوادر الجامعة (.xlsx / .csv).
 */
class EmployeeImportService
{
    public const TEMPLATE_HEADERS = [
        'الرقم الوظيفي',
        'الاسم الكامل',
        'الرقم الوطني',
        'الجنس',
        'تصنيف الكادر',
        'الكلية / الجهة',
        'القسم / الإدارة',
        'الرتبة العلمية',
        'الموقف الوظيفي',
        'الحالة الوظيفية',
        'المسمى الوظيفي',
        'الدرجة الوظيفية',
        'تاريخ التعيين',
        'رقم الهاتف',
        'التخصص الدقيق',
        'الحالة بكشف الراتب',
    ];

    /**
     * خرائط الأسماء البديلة للأعمدة لدعم القالب القياسي وملفات الإكسل السابقة للجامعة.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'employee_number' => ['الرقم الوظيفي', 'رقم الوظيفة', 'employee_number'],
        'full_name_ar' => ['الاسم الكامل', 'الاسم الرباعي', 'الاسم', 'full_name_ar'],
        'national_id' => ['الرقم الوطني', 'رقم الهوية', 'national_id'],
        'gender' => ['الجنس', 'النوع الاجتماعي', 'gender'],
        'staff_type' => ['تصنيف الكادر', 'فئة الكادر (ISA)', 'فئة الكادر', 'staff_type'],
        'faculty' => ['الكلية / الجهة', 'الكلية / الوحدة الأم', 'الجهة', 'الكلية', 'faculty'],
        'department' => ['القسم / الإدارة', 'الادارة/القسم', 'الوحدة / القسم الحالي', 'القسم', 'department'],
        'academic_rank' => ['الرتبة العلمية', 'الدرجة الحالية', 'academic_rank'],
        'job_position' => ['الموقف الوظيفي', 'job_position'],
        'employment_status' => ['الحالة الوظيفية', 'الوضع الحالي', 'employment_status'],
        'job_title' => ['المسمى الوظيفي', 'الوظيفة بكشف الراتب', 'job_title'],
        'job_grade' => ['الدرجة الوظيفية', 'الدرجة بكشف الراتب', 'job_grade'],
        'first_appointment_date' => ['تاريخ التعيين', 'تاريخ التعيين بالوظيفة لاول مرة', 'first_appointment_date'],
        'phone_number' => ['رقم الهاتف', 'رقم التليفون', 'رقم الجوال', 'phone_number'],
        'specialization' => ['التخصص الدقيق', 'التخصص', 'specialization'],
        'payroll_status' => ['الحالة بكشف الراتب', 'حالة الراتب الأخيرة', 'payroll_status'],
        'job_classification' => ['تصنيف الوظيفة', 'تصنيف وظيفة المتعاقد', 'job_classification'],
        'first_contract_date' => ['تاريخ التعاقد الأول', 'تاريخ أول تعاقد', 'first_contract_date'],
        'contract_number' => ['رقم العقد', 'contract_number'],
        'weekly_hours' => ['الساعات الأسبوعية', 'ساعات/أسبوع', 'weekly_hours'],
        'contract_start_date' => ['تاريخ بدء العقد', 'بداية العقد', 'contract_start_date'],
        'contract_end_date' => ['تاريخ انتهاء العقد', 'نهاية العقد', 'contract_end_date'],
    ];

    public function __construct(
        private readonly XlsxSpreadsheetService $spreadsheet
    ) {}

    /**
     * تحليل وفحص ملف البيانات المرفوع وإنتاج معاينة كاملة دون كتابة أي سجل في قاعدة البيانات.
     *
     * @return array<string, mixed>
     */
    public function analyze(
        string $filePath,
        string $extension,
        ?AppUser $user,
        string $mode = 'skip_existing',
        string $defaultStaffType = ''
    ): array {
        $parsed = $this->spreadsheet->parseSpreadsheet($filePath, $extension);
        $rawHeaders = $parsed['headers'];
        $rawRows = $parsed['rows'];

        $columnMap = $this->mapHeaderIndexes($rawHeaders);
        if (! isset($columnMap['full_name_ar'])) {
            throw new \InvalidArgumentException('تعذر العثور على عمود "الاسم الكامل" أو "الاسم" في صف الترويسات.');
        }

        $rawEmpNums = [];
        $rawNatHashes = [];
        foreach ($rawRows as $rawRow) {
            if (isset($columnMap['employee_number'])) {
                $numVal = $this->cleanPlaceholder(trim((string) ($rawRow[$columnMap['employee_number']] ?? '')));
                if ($numVal !== '') {
                    $rawEmpNums[mb_strtolower($numVal)] = true;
                }
            }
            if (isset($columnMap['national_id'])) {
                $natVal = $this->cleanPlaceholder(trim((string) ($rawRow[$columnMap['national_id']] ?? '')));
                if ($natVal !== '') {
                    $hash = EncryptionAtRestService::blindIndex($natVal, 'pii');
                    if ($hash) {
                        $rawNatHashes[$hash] = true;
                    }
                }
            }
        }

        $employeeRelations = [
            'unitAssignments',
            'latestUnitAssignment',
            'academicStaff',
            'administrativeStaff',
            'hourlyContractor',
            'employmentRecords.employmentStatus',
            'payrollRecords.payrollStatus',
            'qualifications',
        ];

        $existingByEmpNum = empty($rawEmpNums)
            ? collect()
            : Employee::with($employeeRelations)
                ->whereIn(DB::raw('LOWER(TRIM(employee_number))'), array_keys($rawEmpNums))
                ->get(['employee_id', 'employee_number'])
                ->keyBy(fn ($e) => mb_strtolower(trim((string) $e->employee_number)));

        $existingByNatHash = empty($rawNatHashes)
            ? collect()
            : Employee::with($employeeRelations)
                ->whereIn('national_id_hash', array_keys($rawNatHashes))
                ->get(['employee_id', 'national_id_hash'])
                ->keyBy('national_id_hash');

        $legacyByNatId = Employee::with($employeeRelations)
            ->whereNotNull('national_id')
            ->whereNull('national_id_hash')
            ->get(['employee_id', 'national_id'])
            ->keyBy(fn ($e) => mb_strtolower(trim((string) $e->national_id)));

        $rootUnit = OrganizationalUnit::rootUnit();

        $seenEmpNums = [];
        $seenNatIds = [];
        $rows = [];
        $stats = [
            'total' => 0,
            'valid_create' => 0,
            'valid_update' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        foreach ($rawRows as $rowIdx => $rawRow) {
            $lineNumber = $rowIdx + 2;
            $extract = fn (string $key): string => isset($columnMap[$key])
                ? trim((string) ($rawRow[$columnMap[$key]] ?? ''))
                : '';

            $fullName = $this->cleanPlaceholder($extract('full_name_ar'));
            $empNumber = $this->cleanPlaceholder($extract('employee_number'));
            $nationalId = $this->cleanPlaceholder($extract('national_id'));
            $genderRaw = $this->cleanPlaceholder($extract('gender'));
            $staffTypeRaw = $this->cleanPlaceholder($extract('staff_type'));
            $facultyName = $this->cleanPlaceholder($extract('faculty'));
            $deptName = $this->cleanPlaceholder($extract('department'));
            $rankName = $this->cleanPlaceholder($extract('academic_rank'));
            $positionName = $this->cleanPlaceholder($extract('job_position'));
            $statusName = $this->cleanPlaceholder($extract('employment_status'));
            $titleName = $this->cleanPlaceholder($extract('job_title'));
            $gradeName = $this->cleanPlaceholder($extract('job_grade'));
            $dateRaw = $this->cleanPlaceholder($extract('first_appointment_date'));
            $phone = $this->cleanPlaceholder($extract('phone_number'));
            $specName = $this->cleanPlaceholder($extract('specialization'));
            $payrollStatusName = $this->cleanPlaceholder($extract('payroll_status'));
            $jobClassification = $this->cleanPlaceholder($extract('job_classification'));
            $firstContractDateRaw = $this->cleanPlaceholder($extract('first_contract_date'));
            $contractNumber = $this->cleanPlaceholder($extract('contract_number'));
            $weeklyHoursRaw = $this->cleanPlaceholder($extract('weekly_hours'));
            $contractStartRaw = $this->cleanPlaceholder($extract('contract_start_date'));
            $contractEndRaw = $this->cleanPlaceholder($extract('contract_end_date'));

            $stats['total']++;
            $errors = [];

            if ($fullName === '') {
                $errors[] = 'الاسم الكامل مفقود.';
            }

            $rawStaffTypeValue = $staffTypeRaw !== '' ? $staffTypeRaw : $defaultStaffType;
            $isDualRole = $this->isDualStaffType($rawStaffTypeValue);
            $subtypes = $this->resolveSubtypes($rawStaffTypeValue);
            if ($jobClassification === '' && in_array('hourly', $subtypes, true)) {
                $rawLower = mb_strtolower($rawStaffTypeValue);
                if (str_contains($rawLower, 'أكاديمي') || str_contains($rawLower, 'اكاديمي') || str_contains($rawLower, 'academic')) {
                    $jobClassification = 'academic';
                }
            }
            if (empty($subtypes)) {
                $errors[] = 'تصنيف الكادر (Disjoint ISA) مفقود أو غير معروف (يجب تحديد: أكاديمي / إداري / متعاقد).';
            } elseif ($user) {
                $classForCheck = $jobClassification !== '' ? $jobClassification : null;
                foreach ($subtypes as $st) {
                    if (! $user->canAccessStaffType($st, $classForCheck)) {
                        $errors[] = "لا تملك صلاحية استيراد كوادر من فئة ({$st}) ضمن نطاقك النوعي المحدد.";
                        break;
                    }
                }
            }

            if ($empNumber !== '') {
                if (! preg_match('/^[A-Za-z0-9_-]{1,50}$/', $empNumber)) {
                    $errors[] = 'الرقم الوظيفي يجب أن يحتوي على أحرف إنجليزية وأرقام والرموز (- أو _) فقط وبحد أقصى 50 محرفاً.';
                }
                $lowerNum = mb_strtolower($empNumber);
                if (isset($seenEmpNums[$lowerNum])) {
                    $errors[] = "تكرار الرقم الوظيفي ({$empNumber}) داخل الملف.";
                }
                $seenEmpNums[$lowerNum] = true;
            }

            if ($nationalId !== '') {
                $lowerNat = mb_strtolower($nationalId);
                if (isset($seenNatIds[$lowerNat])) {
                    $errors[] = "تكرار الرقم الوطني ({$nationalId}) داخل الملف.";
                }
                $seenNatIds[$lowerNat] = true;
            }

            $matchedEmployee = null;
            if ($empNumber !== '' && $existingByEmpNum->has(mb_strtolower($empNumber))) {
                $matchedEmployee = $existingByEmpNum->get(mb_strtolower($empNumber));
            } elseif ($nationalId !== '') {
                $natHash = EncryptionAtRestService::blindIndex($nationalId, 'pii');
                $matchedEmployee = ($natHash ? $existingByNatHash->get($natHash) : null)
                    ?? $legacyByNatId->get(mb_strtolower($nationalId));
            }

            $isCrossScopeMatch = $matchedEmployee !== null && $user !== null && ! $user->canAccessEmployee($matchedEmployee);
            $matchedEmployeeId = $isCrossScopeMatch ? null : $matchedEmployee?->employee_id;

            if ($isCrossScopeMatch) {
                $errors[] = 'البيانات المدخلة لهذا السجل غير متاحة للاستيراد ضمن النطاق المصرح به.';
            } elseif ($matchedEmployee && $mode === 'update_existing' && $user) {
                if (! $user->hasPermission('employees.update')) {
                    $errors[] = 'لا تملك صلاحية التعديل المباشر (employees.update) لتحديث كادر قائم عبر الاستيراد.';
                }
            }

            // فحص نطاق الوحدة التنظيمية للمستخدمين المقيدين بنطاق وحدة/كلية/قسم
            if ($user && ! $user->isSuperAdmin() && ! $user->isUniversityScoped()) {
                $targetUnit = $this->findExistingTargetUnit($facultyName, $deptName, $rootUnit);
                if (! $targetUnit || ! $user->canAccessUnit($targetUnit->organizational_unit_id)) {
                    $errors[] = 'الوحدة التنظيمية المحددة غير موجودة أو خارج نطاق صلاحيتك.';
                }
            }

            $appointmentDate = $this->parseDateValue($dateRaw);
            if ($dateRaw !== '' && $appointmentDate === null) {
                $errors[] = "صيغة تاريخ التعيين غير صالحة ({$dateRaw}).";
            }

            if ($titleName !== '') {
                $titleObj = JobTitle::where('title_name_ar', $titleName)->first();
                $resolvedUnit = $this->findExistingTargetUnit($facultyName, $deptName, $rootUnit);
                if ($titleObj && $resolvedUnit) {
                    $titleErr = app(CareerProgressionService::class)->validateLeadershipTitleAssignment(
                        $matchedEmployee,
                        (string) $titleObj->job_title_id,
                        (string) $resolvedUnit->organizational_unit_id,
                        true,
                        null
                    );
                    if ($titleErr !== null) {
                        $errors[] = $titleErr;
                    }
                }
            }

            $firstContractDate = $this->parseDateValue($firstContractDateRaw);
            $contractStartDate = $this->parseDateValue($contractStartRaw);
            $contractEndDate = $this->parseDateValue($contractEndRaw);

            $weeklyHours = ($weeklyHoursRaw !== '' && is_numeric($weeklyHoursRaw)) ? max(1, (int) $weeklyHoursRaw) : null;

            $gender = StaffConstants::normalizeGender($genderRaw) ?? StaffConstants::GENDER_MALE;

            $action = 'create';
            if (! empty($errors)) {
                $action = 'error';
                $stats['errors']++;
            } elseif ($matchedEmployeeId !== null) {
                if ($mode === 'update_existing') {
                    $action = 'update';
                    $stats['valid_update']++;
                } else {
                    $action = 'skip';
                    $stats['skipped']++;
                }
            } else {
                $stats['valid_create']++;
            }

            $rows[] = [
                'line' => $lineNumber,
                'action' => $action,
                'errors' => $errors,
                'matched_employee_id' => $matchedEmployeeId,
                'payload' => [
                    'employee_number' => $empNumber !== '' ? $empNumber : null,
                    'full_name_ar' => $fullName,
                    'national_id' => $nationalId !== '' ? $nationalId : null,
                    'gender' => $gender,
                    'subtypes' => $subtypes,
                    'is_dual_role' => $isDualRole,
                    'faculty' => $facultyName,
                    'department' => $deptName,
                    'academic_rank' => $rankName,
                    'job_position' => $positionName,
                    'employment_status' => $statusName,
                    'job_title' => $titleName,
                    'job_grade' => $gradeName,
                    'first_appointment_date' => $appointmentDate,
                    'phone_number' => $phone !== '' ? $phone : null,
                    'specialization' => $specName,
                    'payroll_status' => $payrollStatusName,
                    'job_classification' => $jobClassification !== '' ? $jobClassification : null,
                    'first_contract_date' => $firstContractDate,
                    'contract_number' => $contractNumber !== '' ? $contractNumber : null,
                    'weekly_hours' => $weeklyHours,
                    'contract_start_date' => $contractStartDate,
                    'contract_end_date' => $contractEndDate,
                ],
            ];
        }

        $token = (string) Str::uuid();
        $importDir = storage_path('app/private/imports');
        if (! is_dir($importDir)) {
            mkdir($importDir, 0775, true);
        }

        // حذف جلسات المعاينة المنتهية (أقدم من ساعتين) لتقليص بقاء البيانات الحساسة
        $expireCutoff = time() - 7200;
        foreach (glob($importDir.DIRECTORY_SEPARATOR.'*.json') ?: [] as $oldFile) {
            if (is_file($oldFile) && (filemtime($oldFile) ?: time()) < $expireCutoff) {
                @unlink($oldFile);
            }
        }

        $jsonPayload = json_encode([
            'user_id' => $user?->user_id,
            'mode' => $mode,
            'created_at' => now()->toIso8601String(),
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE);

        file_put_contents(
            $importDir.DIRECTORY_SEPARATOR.$token.'.json',
            EncryptionAtRestService::encryptBytes((string) $jsonPayload, 'import'),
            LOCK_EX
        );

        return [
            'token' => $token,
            'mode' => $mode,
            'stats' => $stats,
            'rows' => $rows,
        ];
    }

    /**
     * تنفيذ الاستيراد النهائي المعتمد داخل معاملة قاعدة بيانات ذرية.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function commit(string $token, AppUser $user): array
    {
        if (! Str::isUuid($token)) {
            throw new \InvalidArgumentException('رمز جلسة الاستيراد غير صالح.');
        }

        $path = storage_path('app/private/imports/'.$token.'.json');
        $processingPath = storage_path('app/private/imports/'.$token.'.processing');
        if (! file_exists($path) || ! @rename($path, $processingPath)) {
            throw new \RuntimeException('انتهت صلاحية جلسة معاينة الاستيراد أو يتم تنفيذها حالياً.');
        }

        try {
            if (! EncryptionAtRestService::isEncryptedFile($processingPath)) {
                throw new \RuntimeException('ملف جلسة معاينة الاستيراد غير موثوق أو تالف.');
            }

            $decryptedJson = EncryptionAtRestService::decryptFileContents($processingPath, 'import');
            $data = json_decode($decryptedJson ?: '{}', true);
            if (! is_array($data) || ($data['user_id'] ?? null) !== $user->user_id) {
                abort(403, 'غير مصرح لك بتنفيذ جلسة استيراد تخص مستخدماً آخر.');
            }
        } catch (\Throwable $e) {
            @rename($processingPath, $path);
            throw $e;
        }

        $rows = $data['rows'] ?? [];
        $created = 0;
        $updated = 0;
        $skipped = 0;

        try {
            $canCreateMasterData = $user->isSuperAdmin() || $user->hasPermission('master_data.create');
            RealtimeDispatcher::withoutBurst(function () use ($rows, $user, $canCreateMasterData, &$created, &$updated, &$skipped): void {
                DB::transaction(function () use ($rows, $user, $canCreateMasterData, &$created, &$updated, &$skipped) {
                    $rootUnit = OrganizationalUnit::rootUnit()
                        ?? OrganizationalUnit::create([
                            'unit_name_ar' => 'جامعة إب',
                            'unit_type_id' => UnitType::ensureByCode('university')->unit_type_id,
                            'is_active' => true,
                        ]);

                    /** @var array<string, Specialization> $specMemo */
                    $specMemo = [];
                    /** @var array<string, ?EmploymentStatus> $statusMemo */
                    $statusMemo = [];
                    /** @var array<string, string> $unitMemo */
                    $unitMemo = [];
                    /** @var array<string, ?AcademicRank> $rankMemo */
                    $rankMemo = [];
                    /** @var array<string, ?JobPosition> $positionMemo */
                    $positionMemo = [];
                    /** @var array<string, ?JobTitle> $titleMemo */
                    $titleMemo = [];
                    /** @var array<string, ?JobGrade> $gradeMemo */
                    $gradeMemo = [];
                    /** @var array<string, PayrollStatus> $payrollStatusMemo */
                    $payrollStatusMemo = [];
                    $defaultPosition = JobPosition::where('position_code', 'PERMANENT')->first();

                    $resolveSpecId = static function (string $name) use (&$specMemo, $canCreateMasterData): ?string {
                        if ($name === '') {
                            return null;
                        }
                        if (! array_key_exists($name, $specMemo)) {
                            $existingSpec = Specialization::where('specialization_name_ar', $name)->first();
                            $specMemo[$name] = $existingSpec
                                ?? ($canCreateMasterData
                                    ? Specialization::create(['specialization_name_ar' => $name, 'specialization_type' => 'sub', 'is_active' => true])
                                    : null);
                        }

                        return $specMemo[$name]?->specialization_id;
                    };

                    $resolveStatusMemo = function (string $statusName) use (&$statusMemo): ?EmploymentStatus {
                        if (! array_key_exists($statusName, $statusMemo)) {
                            $statusMemo[$statusName] = $this->resolveStatus($statusName);
                        }

                        return $statusMemo[$statusName];
                    };

                    foreach ($rows as $row) {
                        $action = $row['action'] ?? 'error';
                        if ($action === 'error' || $action === 'skip') {
                            $skipped++;

                            continue;
                        }

                        $p = $row['payload'] ?? [];
                        $subtypes = is_array($p['subtypes'] ?? null) ? $p['subtypes'] : [];
                        $classForCheck = ! empty($p['job_classification']) ? (string) $p['job_classification'] : null;

                        if ($action === 'update' && ! empty($row['matched_employee_id'])) {
                            if (! $user->hasPermission('employees.update')) {
                                $skipped++;

                                continue;
                            }
                            $employee = Employee::find($row['matched_employee_id']);
                            if (! $employee || ! $user->canAccessEmployee($employee)) {
                                $skipped++;

                                continue;
                            }
                            foreach ($subtypes as $st) {
                                if (! $user->canAccessStaffType((string) $st, $classForCheck)) {
                                    $skipped++;

                                    continue 2;
                                }
                            }

                            $specId = $resolveSpecId((string) ($p['specialization'] ?? ''));

                            $statusObj = $resolveStatusMemo((string) ($p['employment_status'] ?? ''));
                            $isActive = $statusObj ? (bool) $statusObj->is_active_status : true;

                            $candidateValues = [
                                'full_name_ar' => $p['full_name_ar'],
                                'national_id' => $p['national_id'] ?? $employee->national_id,
                                'gender' => $p['gender'],
                                'phone_number' => $p['phone_number'] ?? $employee->phone_number,
                                'first_appointment_date' => $p['first_appointment_date'] ?? $employee->first_appointment_date,
                                'exact_specialization_id' => $specId ?? $employee->exact_specialization_id,
                            ];

                            if (! $user->isSuperAdmin()) {
                                $diffNew = [];
                                $diffOld = [];
                                foreach ($candidateValues as $field => $val) {
                                    $oldVal = $employee->{$field} instanceof CarbonInterface
                                        ? $employee->{$field}->toDateString()
                                        : $employee->{$field};
                                    if ((string) ($oldVal ?? '') !== (string) ($val ?? '')) {
                                        $diffNew[$field] = $val;
                                        $diffOld[$field] = $oldVal;
                                    }
                                }

                                $queuedAny = false;
                                if (! empty($diffNew)) {
                                    WorkflowService::submitChangeRequest(
                                        $user,
                                        $employee,
                                        'personal_data',
                                        $diffNew,
                                        'employees',
                                        $employee->employee_id,
                                        $diffOld,
                                        'طلب تعديل بيانات كادر عبر استيراد Excel',
                                        'modification',
                                        null,
                                        $user->isFacultyAdmin() ? 'college_office' : 'web_portal'
                                    );
                                    $queuedAny = true;
                                }

                                if ($queuedAny) {
                                    $updated++;
                                } else {
                                    $skipped++;
                                }

                                continue;
                            }

                            $updatedNotes = ! empty($p['is_dual_role'])
                                ? Employee::appendDualNoteText($employee->notes)
                                : $employee->notes;

                            $employee->update(array_merge($candidateValues, [
                                'notes' => $updatedNotes,
                            ]));

                            $this->syncSubtypes($employee, $p['subtypes'], $p['first_appointment_date'], $p);
                            $updated++;
                        } elseif ($action === 'create') {
                            if (! $user->hasPermission('employees.create') || empty($subtypes)) {
                                $skipped++;

                                continue;
                            }

                            foreach ($subtypes as $st) {
                                if (! $user->canAccessStaffType((string) $st, $classForCheck)) {
                                    $skipped++;

                                    continue 2;
                                }
                            }

                            $unitKey = trim((string) ($p['faculty'] ?? '')).'|'.trim((string) ($p['department'] ?? ''));
                            if (! isset($unitMemo[$unitKey])) {
                                $unitMemo[$unitKey] = $this->resolveOrCreateUnit($rootUnit, (string) ($p['faculty'] ?? ''), (string) ($p['department'] ?? ''), $user);
                            }
                            $unitId = $unitMemo[$unitKey];
                            if (! $user->canAccessUnit($unitId)) {
                                $skipped++;

                                continue;
                            }

                            $isHourlyImport = count($p['subtypes']) === 1 && $p['subtypes'][0] === 'hourly';
                            $rawEmpNum = trim((string) ($p['employee_number'] ?? ''));
                            if ($isHourlyImport) {
                                $rawEmpNum = '';
                            } else {
                                if ($rawEmpNum === '' || ! preg_match('/^[A-Za-z0-9_-]{1,50}$/', $rawEmpNum)) {
                                    $skipped++;

                                    continue;
                                }
                                if (Employee::whereRaw('LOWER(TRIM(employee_number)) = ?', [mb_strtolower($rawEmpNum)])->exists()) {
                                    $skipped++;

                                    continue;
                                }
                            }

                            $rawNatId = trim((string) ($p['national_id'] ?? ''));
                            if ($rawNatId !== '') {
                                $natHash = EncryptionAtRestService::blindIndex($rawNatId, 'pii');
                                if ($natHash && Employee::where('national_id_hash', $natHash)->exists()) {
                                    $skipped++;

                                    continue;
                                }
                            }

                            $specId = $resolveSpecId((string) ($p['specialization'] ?? ''));

                            $statusObj = $resolveStatusMemo((string) ($p['employment_status'] ?? ''));

                            $empNumber = $isHourlyImport ? null : $rawEmpNum;
                            $requiresAccreditation = ! $user->isSuperAdmin();

                            $authorityName = trim((string) ($p['faculty'] !== '' ? $p['faculty'] : $rootUnit->unit_name_ar));
                            $authorityId = $authorityName !== ''
                                ? AppointingAuthority::firstOrCreate(['name_ar' => $authorityName], ['is_active' => true])->appointing_authority_id
                                : null;

                            $startDate = $p['first_appointment_date'] ?? now()->toDateString();

                            if ($requiresAccreditation) {
                                $primarySubtype = ! empty($p['is_dual_role'])
                                    ? 'dual'
                                    : (string) ($p['subtypes'][0] ?? 'administrative');
                                $deferredPayload = array_filter([
                                    'employee_number' => $empNumber,
                                    'national_id' => $p['national_id'],
                                    'full_name_ar' => $p['full_name_ar'],
                                    'gender' => $p['gender'],
                                    'phone_number' => $p['phone_number'],
                                    'first_appointment_date' => $startDate,
                                    'appointing_authority_id' => $authorityId,
                                    'exact_specialization_id' => $specId,
                                    'notes' => ! empty($p['is_dual_role']) ? Employee::appendDualNoteText(null) : null,
                                    'staff_type' => $primarySubtype,
                                    'organizational_unit_id' => $unitId,
                                    'employment_status_id' => $statusObj?->employment_status_id,
                                    'start_date' => $startDate,
                                    'job_classification' => $p['job_classification'] ?? null,
                                    'first_contract_date' => $p['first_contract_date'] ?? null,
                                    'contract_number' => $p['contract_number'] ?? null,
                                    'weekly_hours' => $p['weekly_hours'] ?? null,
                                    'contract_start_date' => $p['contract_start_date'] ?? null,
                                    'contract_end_date' => $p['contract_end_date'] ?? ($p['contract_start_date'] ?? null),
                                ], fn ($v) => $v !== null && $v !== '');

                                $authority = WorkflowService::deriveCompetentAuthority(null, 'personal_data', 'employees', 'accreditation', $deferredPayload);
                                WorkflowService::submitChangeRequest(
                                    $user,
                                    null,
                                    'personal_data',
                                    $deferredPayload,
                                    'employees',
                                    null,
                                    null,
                                    'طلب اعتماد كادر وارد من الاستيراد الجماعي عبر Excel: '.$p['full_name_ar'],
                                    'accreditation',
                                    $authority,
                                    'web_portal'
                                );
                                $created++;

                                continue;
                            }

                            $employee = Employee::create([
                                'employee_number' => $empNumber,
                                'national_id' => $p['national_id'],
                                'full_name_ar' => $p['full_name_ar'],
                                'gender' => $p['gender'],
                                'phone_number' => $p['phone_number'],
                                'first_appointment_date' => $startDate,
                                'appointing_authority_id' => $authorityId,
                                'exact_specialization_id' => $specId,
                                'notes' => ! empty($p['is_dual_role']) ? Employee::appendDualNoteText(null) : null,
                            ]);

                            $this->syncSubtypes($employee, $p['subtypes'], $p['first_appointment_date'], $p);

                            EmployeeUnitAssignment::create([
                                'employee_id' => $employee->employee_id,
                                'organizational_unit_id' => $unitId,
                                'start_date' => $startDate,
                                'end_date' => null,
                                'is_primary_unit' => true,
                            ]);

                            if (in_array('academic', $p['subtypes'], true) && $p['academic_rank'] !== '') {
                                $rankKey = (string) $p['academic_rank'];
                                if (! array_key_exists($rankKey, $rankMemo)) {
                                    $rankMemo[$rankKey] = $this->resolveAcademicRank($rankKey);
                                }
                                $rank = $rankMemo[$rankKey];
                                if ($rank) {
                                    AcademicRankHistory::create([
                                        'employee_id' => $employee->employee_id,
                                        'academic_rank_id' => $rank->academic_rank_id,
                                        'start_date' => $startDate,
                                        'end_date' => null,
                                    ]);
                                }
                            }

                            if ($p['job_position'] !== '') {
                                $posKey = (string) $p['job_position'];
                                if (! array_key_exists($posKey, $positionMemo)) {
                                    $existingPos = JobPosition::where('position_name_ar', $posKey)->first();
                                    $positionMemo[$posKey] = $existingPos
                                        ?? ($canCreateMasterData
                                            ? JobPosition::create(['position_name_ar' => $posKey, 'position_code' => 'POS_'.Str::upper(Str::substr(md5($posKey), 0, 8)), 'is_active' => true])
                                            : null);
                                }
                                $positionObj = $positionMemo[$posKey] ?? $defaultPosition;
                            } else {
                                $positionObj = $defaultPosition;
                            }

                            if ($p['job_title'] !== '') {
                                $titleKey = (string) $p['job_title'];
                                if (! array_key_exists($titleKey, $titleMemo)) {
                                    $existingTitle = JobTitle::where('title_name_ar', $titleKey)->first();
                                    $titleMemo[$titleKey] = $existingTitle
                                        ?? ($canCreateMasterData
                                            ? JobTitle::create(['title_name_ar' => $titleKey, 'is_active' => true])
                                            : null);
                                }
                                $titleObj = $titleMemo[$titleKey];
                            } else {
                                $titleObj = null;
                            }

                            if ($p['job_grade'] !== '') {
                                $gradeKey = (string) $p['job_grade'];
                                if (! array_key_exists($gradeKey, $gradeMemo)) {
                                    $existingGrade = JobGrade::where('grade_name_ar', $gradeKey)->first();
                                    $gradeMemo[$gradeKey] = $existingGrade
                                        ?? ($canCreateMasterData
                                            ? JobGrade::create(['grade_name_ar' => $gradeKey, 'grade_code' => 'GRD_'.Str::upper(Str::substr(md5($gradeKey), 0, 8))])
                                            : null);
                                }
                                $gradeObj = $gradeMemo[$gradeKey];
                            } else {
                                $gradeObj = null;
                            }

                            if (! $isHourlyImport) {
                                EmploymentRecord::create([
                                    'employee_id' => $employee->employee_id,
                                    'employment_status_id' => $statusObj?->employment_status_id,
                                    'job_position_id' => $positionObj?->job_position_id,
                                    'job_title_id' => $titleObj?->job_title_id,
                                    'start_date' => $startDate,
                                    'is_primary' => true,
                                    'notes' => 'تم الاستيراد عبر بوابة Excel التفاعلية',
                                ]);
                            }

                            if ($gradeObj && in_array('administrative', $p['subtypes'], true)) {
                                AdministrativeGradeHistory::create([
                                    'employee_id' => $employee->employee_id,
                                    'job_grade_id' => $gradeObj->job_grade_id,
                                    'start_date' => $startDate,
                                ]);
                            }

                            if ($p['payroll_status'] !== '') {
                                $psKey = (string) $p['payroll_status'];
                                if (! array_key_exists($psKey, $payrollStatusMemo)) {
                                    $existingPs = PayrollStatus::where('status_name_ar', $psKey)->first();
                                    $payrollStatusMemo[$psKey] = $existingPs
                                        ?? ($canCreateMasterData
                                            ? PayrollStatus::create(['status_name_ar' => $psKey, 'status_code' => 'PS_'.Str::upper(Str::substr(md5($psKey), 0, 8)), 'scope' => 'all', 'is_active' => true])
                                            : null);
                                }
                                $psObj = $payrollStatusMemo[$psKey];

                                if ($psObj !== null) {
                                    PayrollRecord::create([
                                        'employee_id' => $employee->employee_id,
                                        'payroll_month' => now()->format('Y-m'),
                                        'payroll_status_id' => $psObj->payroll_status_id,
                                        'job_title_id' => $titleObj?->job_title_id,
                                        'job_grade_id' => $gradeObj?->job_grade_id,
                                        'notes' => 'كشف راتب ابتدائي من استيراد Excel',
                                    ]);
                                }
                            }

                            $created++;
                        } else {
                            $skipped++;
                        }
                    }
                });
            });
        } catch (\Throwable $e) {
            @rename($processingPath, $path);
            throw $e;
        }

        @unlink($processingPath);

        AuditLogService::log('EMPLOYEE_EXCEL_IMPORT', 'employees', null, null, [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
        StaffConstants::clearStatsCache();

        if (($created + $updated) > 0) {
            if ($user->isSuperAdmin()) {
                RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged(
                    'batch_import',
                    null,
                    null,
                    null,
                    null,
                    (string) $user->user_id,
                    $created + $updated
                ));
            } else {
                RealtimeDispatcher::dispatch(new ChangeRequestChanged(
                    '',
                    'batch_import',
                    'pending',
                    (string) $user->user_id,
                    null,
                    null,
                    (string) $user->user_id
                ));
            }
            RealtimeDispatcher::dispatch(new DashboardMetricsInvalidated(['employees', 'change_requests']));
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<int, string>  $rawHeaders
     * @return array<string, int>
     */
    private function mapHeaderIndexes(array $rawHeaders): array
    {
        $normalized = array_map(fn ($h) => $this->normalizeHeader($h), $rawHeaders);
        $map = [];

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                $target = $this->normalizeHeader($alias);
                $idx = array_search($target, $normalized, true);
                if ($idx !== false) {
                    $map[$field] = (int) $idx;
                    break;
                }
            }
        }

        return $map;
    }

    private function normalizeHeader(string $header): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($header)) ?? '');
    }

    private function cleanPlaceholder(string $value): string
    {
        $v = trim($value);

        return in_array($v, ['', 'غير محدد', '-', '—', 'N/A', 'null'], true) ? '' : $v;
    }

    /**
     * @return array<int, string>
     */
    private function isDualStaffType(string $raw): bool
    {
        $v = mb_strtolower(trim($raw));

        return $v !== '' && (str_contains($v, 'مزدوج') || str_contains($v, 'dual'));
    }

    /**
     * يحسم الفئة الحصرية الواحدة للكادر وفق قيد Disjoint + Total ISA (أكاديمي / إداري / متعاقد).
     *
     * @return list<string>
     */
    private function resolveSubtypes(string $raw): array
    {
        $v = mb_strtolower(trim($raw));
        if ($v === '') {
            return [];
        }

        if (str_contains($v, 'ساع') || str_contains($v, 'hourly') || str_contains($v, 'متعاقد')) {
            return ['hourly'];
        }
        if (str_contains($v, 'مزدوج') || str_contains($v, 'dual')) {
            return ['academic'];
        }
        if (str_contains($v, 'أكاديمي') || str_contains($v, 'اكاديمي') || str_contains($v, 'academic') || str_contains($v, 'تدريس')) {
            return ['academic'];
        }
        if (str_contains($v, 'إداري') || str_contains($v, 'اداري') || str_contains($v, 'administrative') || str_contains($v, 'فني')) {
            return ['administrative'];
        }

        return [];
    }

    private function syncSubtypes(Employee $employee, array $subtypes, ?string $startDate, array $payload = []): void
    {
        $date = $startDate ?? now()->toDateString();
        $primary = $subtypes[0] ?? null;

        if ($primary === 'hourly') {
            AcademicStaff::where('employee_id', $employee->employee_id)->delete();
            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();

            $contractStart = $payload['contract_start_date'] ?? $date;
            $firstContract = $payload['first_contract_date'] ?? $contractStart;

            $hourly = HourlyContractor::updateOrCreate(
                ['employee_id' => $employee->employee_id],
                array_filter([
                    'first_contract_date' => $firstContract,
                    'job_classification' => StaffConstants::normalizeHourlyClassification($payload['job_classification'] ?? null),
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $payload['contract_end_date'] ?? null,
                    'weekly_hours' => $payload['weekly_hours'] ?? null,
                ], fn ($v) => $v !== null)
            );

            $hasContractDetails = isset($payload['contract_number'])
                || isset($payload['contract_end_date'])
                || isset($payload['weekly_hours']);

            if ($hasContractDetails && $contractStart) {
                $hourly->syncPrimaryContract([
                    'contract_number' => $payload['contract_number'] ?? ContractorContract::nextContractNumberForDate($contractStart),
                    'weekly_hours' => $payload['weekly_hours'] ?? null,
                    'contract_start_date' => $contractStart,
                    'contract_end_date' => $payload['contract_end_date'] ?? $contractStart,
                ]);
            }
        } elseif ($primary === 'academic') {
            AdministrativeStaff::where('employee_id', $employee->employee_id)->delete();
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();

            AcademicStaff::firstOrCreate(
                ['employee_id' => $employee->employee_id],
                ['academic_appointment_date' => $date]
            );
        } elseif ($primary === 'administrative') {
            AcademicStaff::where('employee_id', $employee->employee_id)->delete();
            HourlyContractor::where('employee_id', $employee->employee_id)->delete();

            AdministrativeStaff::firstOrCreate(
                ['employee_id' => $employee->employee_id],
                ['admin_appointment_date' => $date]
            );
        }
    }

    private function findExistingTargetUnit(string $facultyName, string $deptName, ?OrganizationalUnit $root): ?OrganizationalUnit
    {
        $faculty = $facultyName !== ''
            ? OrganizationalUnit::where('unit_name_ar', $facultyName)->first()
            : null;

        if ($deptName !== '' && $deptName !== 'عام') {
            if ($faculty) {
                $descendantIds = OrganizationalUnit::selfAndDescendantIds($faculty->organizational_unit_id);
                $scopedDept = OrganizationalUnit::whereIn('organizational_unit_id', $descendantIds)
                    ->where('unit_name_ar', $deptName)
                    ->first();
                if ($scopedDept) {
                    return $scopedDept;
                }
            }

            $dept = OrganizationalUnit::where('unit_name_ar', $deptName)->first();
            if ($dept) {
                return $dept;
            }
        }
        if ($faculty) {
            return $faculty;
        }

        return $root;
    }

    private function resolveOrCreateUnit(
        OrganizationalUnit $root,
        string $facultyName,
        string $deptName,
        ?AppUser $user
    ): string {
        $allowAutoCreate = $user !== null
            && ($user->isSuperAdmin() || ($user->isUniversityScoped() && $user->hasPermission('master_data.create')));

        $targetUnit = $this->findExistingTargetUnit($facultyName, $deptName, null);
        if ($targetUnit) {
            return $targetUnit->organizational_unit_id;
        }

        if (! $allowAutoCreate || $facultyName === '') {
            return $root->organizational_unit_id;
        }

        $faculty = OrganizationalUnit::where('unit_name_ar', $facultyName)->first()
            ?? OrganizationalUnit::create([
                'unit_name_ar' => $facultyName,
                'parent_unit_id' => $root->organizational_unit_id,
                'unit_type' => 'faculty',
                'is_active' => true,
            ]);

        if ($deptName !== '' && $deptName !== 'عام') {
            $dept = OrganizationalUnit::where('unit_name_ar', $deptName)
                ->where('parent_unit_id', $faculty->organizational_unit_id)
                ->first()
                ?? OrganizationalUnit::create([
                    'unit_name_ar' => $deptName,
                    'parent_unit_id' => $faculty->organizational_unit_id,
                    'unit_type' => 'department',
                    'is_active' => true,
                ]);

            return $dept->organizational_unit_id;
        }

        return $faculty->organizational_unit_id;
    }

    private function resolveStatus(string $statusRaw): ?EmploymentStatus
    {
        if ($statusRaw === '') {
            return EmploymentStatus::where('status_code', 'ACTIVE')->first();
        }

        return EmploymentStatus::where('status_name_ar', $statusRaw)->first()
            ?? EmploymentStatus::firstOrCreate(
                ['status_name_ar' => $statusRaw],
                ['status_code' => 'ST_'.Str::upper(Str::substr(md5($statusRaw), 0, 8)), 'is_active_status' => true]
            );
    }

    private function resolveAcademicRank(string $rankRaw): ?AcademicRank
    {
        if ($rankRaw === '') {
            return null;
        }

        $exact = AcademicRank::where('rank_name_ar', $rankRaw)->first();
        if ($exact) {
            return $exact;
        }

        if (str_contains($rankRaw, 'مشارك')) {
            return AcademicRank::where('rank_code', 'ASSOC_PROF')->first();
        }
        if (str_contains($rankRaw, 'مساعد')) {
            return AcademicRank::where('rank_code', 'ASST_PROF')->first();
        }
        if (str_contains($rankRaw, 'استاذ') || str_contains($rankRaw, 'أستاذ')) {
            return AcademicRank::where('rank_code', 'PROF')->first();
        }
        if (str_contains($rankRaw, 'مدرس')) {
            return AcademicRank::where('rank_code', 'LECTURER')->first();
        }
        if (str_contains($rankRaw, 'معيد')) {
            return AcademicRank::where('rank_code', 'TEACHING_ASST')->first();
        }

        return AcademicRank::first();
    }

    private function parseDateValue(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}$/', $raw)) {
            return $raw.'-01-01';
        }

        try {
            return Carbon::parse(str_replace('/', '-', $raw))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
