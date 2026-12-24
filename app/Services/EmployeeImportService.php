<?php

namespace App\Services;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppointingAuthority;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\QualificationGrade;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\UnitType;
use App\Models\University;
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
    /**
     * الترتيب القياسي المعتمد لقالب قاعدة بيانات الكادر الأكاديمي بالجامعة (44 عموداً: A..AR).
     */
    public const TEMPLATE_HEADERS = [
        'م',
        'الاسم',
        'الجنس',
        'تاريخ الميلاد',
        'محل الميلاد',
        'الموقف الوظيفي',
        'الرقم الوطني',
        'الرقم الوظيفي',
        'الحالة بكشف الراتب',
        'الوظيفة بكشف الراتب',
        'الدرجة بكشف الراتب',
        'تاريخ التعيين بالوظيفة لاول مرة',
        'الجهة المعين بها',
        'تاريخ التعين بالجامعة اكاديمي',
        'المؤهل عند التعيين بالجامعة اكاديمي',
        'الدرجة المعين فيها',
        'الجهة',
        'الادارة/القسم',
        'الدرجة الحالية',
        'الوضع الحالي',
        'تخصص بك',
        'تقدير بك',
        'تاريخ بك',
        'جامعة بك',
        'الدولة بك',
        'تخصص مج',
        'تاريخ مج',
        'جامعة مج',
        'الدولة مج',
        'تخصص دك',
        'تاريخ دك',
        'جامعة دك',
        'الدولة دك',
        'رقم التليفون',
        'اسم الملف الالكتروني',
        'الرابط',
        'محل الميلاد',
        'اسم ملف الربط التلقائي',
        'رقم اخر قرار',
        'نوعة',
        'تاريخ صدوره',
        'تاريخ انتهائه',
        'حالة القرار',
        'ملاحظات',
    ];

    /**
     * صفوف الترويسات المجمعة العلوية (صف 1 وصف 2) المطابقة لملف الجامعة الرسمي.
     *
     * @var list<array<int, array{label: string, start: int, end: int, style?: int}>>
     */
    public const TEMPLATE_GROUP_ROWS = [
        [
            ['label' => 'قاعدة بيانات الكادر الاكاديمي بالجامعة', 'start' => 0, 'end' => 19, 'style' => 4],
            ['label' => 'بيانات المؤهلات العلمية', 'start' => 20, 'end' => 32, 'style' => 4],
            ['label' => 'البيانات الإضافية والربط وآخر قرار', 'start' => 33, 'end' => 43, 'style' => 4],
        ],
        [
            ['label' => 'الوضع بحسب أخر كشف راتب فبراير 2026', 'start' => 8, 'end' => 10, 'style' => 5],
            ['label' => 'الوضع بحسب بيانات الملفات في الادارة العامة للشئون الاكاديمية', 'start' => 11, 'end' => 19, 'style' => 5],
            ['label' => 'بيانات شهادة البكالوريوس', 'start' => 20, 'end' => 24, 'style' => 5],
            ['label' => 'بيانات شهادة الماجستير', 'start' => 25, 'end' => 28, 'style' => 5],
            ['label' => 'بيانات شهادة الدكتوراه', 'start' => 29, 'end' => 32, 'style' => 5],
            ['label' => 'بيانات اخر قرار أيفاد / تفرغ / اجازة وتاريخه وحالته', 'start' => 38, 'end' => 43, 'style' => 5],
        ],
    ];

    /**
     * خرائط الأسماء البديلة للأعمدة لدعم القالب الأكاديمي (44 عموداً) والقالب القياسي السابق.
     *
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'row_serial' => ['م', '#'],
        'full_name_ar' => ['الاسم الكامل', 'الاسم الرباعي', 'الاسم', 'full_name_ar'],
        'gender' => ['الجنس', 'النوع الاجتماعي', 'gender'],
        'date_of_birth' => ['تاريخ الميلاد', 'الميلاد', 'date_of_birth'],
        'birth_governorate' => ['محافظة الميلاد', 'المحافظة', 'birth_governorate'],
        'place_of_birth' => ['محل الميلاد', 'مكان الميلاد', 'place_of_birth'],
        'job_position' => ['الموقف الوظيفي', 'job_position'],
        'national_id' => ['الرقم الوطني', 'رقم الهوية', 'national_id'],
        'employee_number' => ['الرقم الوظيفي', 'رقم الوظيفة', 'employee_number'],
        'payroll_status' => ['الحالة بكشف الراتب', 'حالة كشف الراتب', 'payroll_status'],
        'job_title' => ['الوظيفة بكشف الراتب', 'المسمى الوظيفي', 'job_title'],
        'job_grade' => ['الدرجة بكشف الراتب', 'الدرجة الوظيفية', 'job_grade'],
        'first_appointment_date' => ['تاريخ التعيين بالوظيفة لاول مرة', 'تاريخ التعين بالوظيفة لاول مرة', 'تاريخ التعيين', 'first_appointment_date'],
        'appointing_authority' => ['الجهة المعين بها', 'جهة التعيين', 'appointing_authority'],
        'academic_appointment_date' => ['تاريخ التعين بالجامعة اكاديمي', 'تاريخ التعيين بالجامعة اكاديمي', 'تاريخ التعيين الاكاديمي', 'academic_appointment_date'],
        'appointment_qual_level' => ['المؤهل عند التعيين بالجامعة اكاديمي', 'المؤهل عند التعين بالجامعة اكاديمي', 'مؤهل التعيين', 'appointment_qual_level'],
        'initial_academic_rank' => ['الدرجة المعين فيها', 'الرتبة المعين فيها', 'رتبة التعيين', 'initial_academic_rank'],
        'faculty' => ['الجهة', 'الكلية / الجهة', 'الكلية / الوحدة الأم', 'الكلية', 'faculty'],
        'department' => ['الادارة/القسم', 'الادارة / القسم', 'القسم / الإدارة', 'الوحدة / القسم الحالي', 'القسم', 'department'],
        'academic_rank' => ['الدرجة الحالية', 'الرتبة العلمية', 'academic_rank'],
        'employment_status' => ['الوضع الحالي', 'الحالة الوظيفية', 'employment_status'],
        'bachelor_specialization' => ['تخصص بك', 'تخصص البكالوريوس', 'bachelor_specialization'],
        'bachelor_grade' => ['تقدير بك', 'تقدير البكالوريوس', 'bachelor_grade'],
        'bachelor_date' => ['تاريخ بك', 'تاريخ تخرج بك', 'تاريخ البكالوريوس', 'bachelor_date'],
        'bachelor_university' => ['جامعة بك', 'جامعة البكالوريوس', 'bachelor_university'],
        'bachelor_country' => ['الدولة بك', 'دولة بك', 'دولة البكالوريوس', 'bachelor_country'],
        'master_specialization' => ['تخصص مج', 'تخصص الماجستير', 'master_specialization'],
        'master_date' => ['تاريخ مج', 'تاريخ تخرج مج', 'تاريخ الماجستير', 'master_date'],
        'master_university' => ['جامعة مج', 'جامعة الماجستير', 'master_university'],
        'master_country' => ['الدولة مج', 'دولة مج', 'دولة الماجستير', 'master_country'],
        'phd_specialization' => ['تخصص دك', 'تخصص الدكتوراه', 'phd_specialization'],
        'phd_date' => ['تاريخ دك', 'تاريخ تخرج دك', 'تاريخ الدكتوراه', 'phd_date'],
        'phd_university' => ['جامعة دك', 'جامعة الدكتوراه', 'phd_university'],
        'phd_country' => ['الدولة دك', 'دولة دك', 'دولة الدكتوراه', 'phd_country'],
        'phone_number' => ['رقم التليفون', 'رقم الهاتف', 'رقم الجوال', 'phone_number'],
        'electronic_file_name' => ['اسم الملف الالكتروني', 'electronic_file_name'],
        'electronic_file_link' => ['الرابط', 'رابط الملف', 'electronic_file_link'],
        'auto_link_file_name' => ['اسم ملف الربط التلقائي', 'auto_link_file_name'],
        'decision_number' => ['رقم اخر قرار', 'رقم القرار', 'decision_number'],
        'decision_type' => ['نوعة', 'نوعه', 'نوع القرار', 'decision_type'],
        'decision_issue_date' => ['تاريخ صدوره', 'تاريخ اصدار القرار', 'تاريخ الإصدار', 'decision_issue_date'],
        'decision_end_date' => ['تاريخ انتهائه', 'تاريخ انتهاء القرار', 'decision_end_date'],
        'decision_status' => ['حالة القرار', 'decision_status'],
        'notes' => ['ملاحظات', 'ملاحظة', 'notes'],
        'staff_type' => ['تصنيف الكادر', 'فئة الكادر (ISA)', 'فئة الكادر', 'staff_type'],
        'specialization' => ['التخصص الدقيق', 'التخصص', 'specialization'],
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
        $allRows = $this->spreadsheet->parseSpreadsheetRows($filePath, $extension);
        $located = $this->locateHeaderRow($allRows);
        $rawHeaders = $located['headers'];
        $rawRows = $located['dataRows'];
        $headerRowLine = $located['index'] + 1;

        $headerMaps = $this->mapHeaderIndexesAll($rawHeaders);
        $columnMap = $headerMaps['first'];
        $columnAllMap = $headerMaps['all'];
        if (! isset($columnMap['full_name_ar'])) {
            throw new \InvalidArgumentException('تعذر العثور على عمود "الاسم الكامل" أو "الاسم" في صف الترويسات.');
        }

        $isAcademicSchema = isset($columnMap['academic_appointment_date'])
            || isset($columnMap['appointment_qual_level'])
            || isset($columnMap['bachelor_specialization'])
            || isset($columnMap['master_specialization'])
            || isset($columnMap['phd_specialization'])
            || isset($columnMap['initial_academic_rank']);
        $effectiveDefaultStaffType = $defaultStaffType !== ''
            ? $defaultStaffType
            : ($isAcademicSchema && ! isset($columnMap['staff_type']) ? 'أكاديمي' : '');
        $schemaLabel = $isAcademicSchema
            ? 'قاعدة بيانات الكادر الأكاديمي ('.count($columnMap).' عمود متطابق)'
            : 'القالب العام لاستيراد الكادر ('.count($columnMap).' عمود متطابق)';

        $rawEmpNums = [];
        $rawNatHashes = [];
        foreach ($rawRows as $rawRow) {
            if (isset($columnMap['employee_number'])) {
                $numVal = $this->normalizeDigits($this->cleanPlaceholder(trim((string) ($rawRow[$columnMap['employee_number']] ?? ''))));
                if ($numVal !== '') {
                    $rawEmpNums[mb_strtolower($numVal)] = true;
                }
            }
            if (isset($columnMap['national_id'])) {
                $natVal = $this->normalizeDigits($this->cleanPlaceholder(trim((string) ($rawRow[$columnMap['national_id']] ?? ''))));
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
            'qualifications',
        ];

        $existingByEmpNum = empty($rawEmpNums)
            ? collect()
            : Employee::with($employeeRelations)
                ->whereIn(DB::raw('LOWER(TRIM(employee_number))'), array_keys($rawEmpNums))
                ->get(['employee_id', 'employee_number'])
                ->keyBy(fn ($e) => mb_strtolower(trim((string) $e->employee_number)));

        $existingByNatHash = collect();

        $legacyByNatId = Employee::with($employeeRelations)
            ->whereNotNull('national_id')
            ->get(['employee_id', 'national_id'])
            ->keyBy(fn ($e) => mb_strtolower(trim((string) $e->national_id)));

        $isPgsql = DB::getDriverName() === 'pgsql';
        $existingByNormNameQuery = Employee::with($employeeRelations)
            ->select(['employee_id', 'full_name_ar']);
        if ($isPgsql) {
            $existingByNormNameQuery->selectRaw('uas_normalize_ar(full_name_ar::text) as norm_name');
        }
        $existingByNormName = $existingByNormNameQuery
            ->get()
            ->keyBy(fn ($e) => $isPgsql
                ? (string) $e->norm_name
                : $this->normalizeArabicName((string) $e->full_name_ar));

        $inactiveNormNames = [];
        $inactiveRowsQuery = DB::table('employees')->where('is_active', false);
        if ($isPgsql) {
            $inactiveRowsQuery->selectRaw('uas_normalize_ar(full_name_ar::text) as norm_name');
        } else {
            $inactiveRowsQuery->select('full_name_ar');
        }
        foreach ($inactiveRowsQuery->get() as $inactiveRow) {
            $key = $isPgsql
                ? (string) $inactiveRow->norm_name
                : $this->normalizeArabicName((string) $inactiveRow->full_name_ar);
            if ($key !== '') {
                $inactiveNormNames[$key] = true;
            }
        }

        $rootUnit = OrganizationalUnit::rootUnit();

        $seenEmpNums = [];
        $seenNatIds = [];
        $seenNormNames = [];
        $rows = [];
        $stats = [
            'total' => 0,
            'valid_create' => 0,
            'valid_update' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];

        foreach ($rawRows as $rowIdx => $rawRow) {
            $lineNumber = $headerRowLine + $rowIdx + 1;
            $extract = fn (string $key): string => isset($columnMap[$key])
                ? trim((string) ($rawRow[$columnMap[$key]] ?? ''))
                : '';
            $extractFirstNonEmpty = function (string $key) use ($columnAllMap, $rawRow): string {
                foreach ($columnAllMap[$key] ?? [] as $idx) {
                    $val = $this->cleanPlaceholder(trim((string) ($rawRow[$idx] ?? '')));
                    if ($val !== '') {
                        return $val;
                    }
                }

                return '';
            };

            $fullName = $this->cleanPlaceholder($extract('full_name_ar'));
            $empNumber = $this->normalizeDigits($this->cleanPlaceholder($extract('employee_number')));
            $nationalId = $this->normalizeDigits($this->cleanPlaceholder($extract('national_id')));
            $genderRaw = $this->cleanPlaceholder($extract('gender'));
            $birthDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('date_of_birth')));
            $placeOfBirth = $extractFirstNonEmpty('place_of_birth');
            $birthGovernorateName = $extractFirstNonEmpty('birth_governorate');
            $staffTypeRaw = $this->cleanPlaceholder($extract('staff_type'));
            $facultyName = $this->cleanPlaceholder($extract('faculty'));
            $deptName = $this->cleanPlaceholder($extract('department'));
            $appointingAuthority = $this->cleanPlaceholder($extract('appointing_authority'));
            $initialRankName = $this->cleanPlaceholder($extract('initial_academic_rank'));
            $rankName = $this->cleanPlaceholder($extract('academic_rank'));
            $positionName = $this->cleanPlaceholder($extract('job_position'));
            $payrollStatusName = $this->cleanPlaceholder($extract('payroll_status'));
            $statusName = $this->cleanPlaceholder($extract('employment_status'));
            $titleName = $this->cleanPlaceholder($extract('job_title'));
            $gradeName = $this->cleanPlaceholder($extract('job_grade'));
            $dateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('first_appointment_date')));
            $academicDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('academic_appointment_date')));
            $appointmentQualLevel = $this->cleanPlaceholder($extract('appointment_qual_level'));
            $phone = $this->normalizeDigits($this->cleanPlaceholder($extract('phone_number')));
            $specName = $this->cleanPlaceholder($extract('specialization'));
            $jobClassification = $this->cleanPlaceholder($extract('job_classification'));
            $firstContractDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('first_contract_date')));
            $contractNumber = $this->cleanPlaceholder($extract('contract_number'));
            $weeklyHoursRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('weekly_hours')));
            $contractStartRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('contract_start_date')));
            $contractEndRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('contract_end_date')));

            $bachelorSpec = $this->cleanPlaceholder($extract('bachelor_specialization'));
            $bachelorGrade = $this->cleanPlaceholder($extract('bachelor_grade'));
            $bachelorDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('bachelor_date')));
            $bachelorUniversity = $this->cleanPlaceholder($extract('bachelor_university'));
            $bachelorCountry = $this->cleanPlaceholder($extract('bachelor_country'));

            $masterSpec = $this->cleanPlaceholder($extract('master_specialization'));
            $masterDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('master_date')));
            $masterUniversity = $this->cleanPlaceholder($extract('master_university'));
            $masterCountry = $this->cleanPlaceholder($extract('master_country'));

            $phdSpec = $this->cleanPlaceholder($extract('phd_specialization'));
            $phdDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('phd_date')));
            $phdUniversity = $this->cleanPlaceholder($extract('phd_university'));
            $phdCountry = $this->cleanPlaceholder($extract('phd_country'));

            $electronicFileName = $this->cleanPlaceholder($extract('electronic_file_name'));
            $electronicFileLink = $this->cleanPlaceholder($extract('electronic_file_link'));
            $autoLinkFileName = $this->cleanPlaceholder($extract('auto_link_file_name'));

            $decisionNumber = $this->cleanPlaceholder($extract('decision_number'));
            $decisionType = $this->cleanPlaceholder($extract('decision_type'));
            $decisionIssueDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('decision_issue_date')));
            $decisionEndDateRaw = $this->normalizeDigits($this->cleanPlaceholder($extract('decision_end_date')));
            $decisionStatus = $this->cleanPlaceholder($extract('decision_status'));
            $notes = $this->cleanPlaceholder($extract('notes'));

            // اشتقاق التخصص الدقيق تلقائياً من أعلى مؤهل متوفر إن لم يُمرر عمود مستقل
            if ($specName === '') {
                $specName = $phdSpec !== '' ? $phdSpec : ($masterSpec !== '' ? $masterSpec : $bachelorSpec);
            }

            // تجاهل الصفوف الفارغة تماماً (مثلاً صفوف مرقمة بدون اسم أو بيانات)
            if ($fullName === '' && $empNumber === '' && $nationalId === '' && $facultyName === '' && $deptName === '') {
                continue;
            }

            $stats['total']++;
            $errors = [];

            if ($fullName === '') {
                $errors[] = 'الاسم الكامل مفقود.';
            }

            $rawStaffTypeValue = $staffTypeRaw !== '' ? $staffTypeRaw : $effectiveDefaultStaffType;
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

            $normFullName = $fullName !== '' ? $this->normalizeArabicName($fullName) : '';
            if ($normFullName !== '') {
                if (isset($seenNormNames[$normFullName])) {
                    $errors[] = "تكرار الاسم الكامل ({$fullName}) داخل الملف.";
                }
                $seenNormNames[$normFullName] = true;
            }

            $matchedEmployee = null;
            if ($empNumber !== '' && $existingByEmpNum->has(mb_strtolower($empNumber))) {
                $matchedEmployee = $existingByEmpNum->get(mb_strtolower($empNumber));
            } elseif ($nationalId !== '') {
                $natHash = EncryptionAtRestService::blindIndex($nationalId, 'pii');
                $matchedEmployee = ($natHash ? $existingByNatHash->get($natHash) : null)
                    ?? $legacyByNatId->get(mb_strtolower($nationalId));
            }
            if ($matchedEmployee === null && $normFullName !== '' && $existingByNormName->has($normFullName)) {
                $matchedEmployee = $existingByNormName->get($normFullName);
            }
            if ($matchedEmployee === null && $normFullName !== '' && isset($inactiveNormNames[$normFullName])) {
                $errors[] = "الاسم ({$fullName}) مسجل مسبقاً في سجل غير نشط/مؤرشف ولا يمكن تكراره.";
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

            $birthDate = $this->parseDateValue($birthDateRaw);
            $academicAppointmentDate = $this->parseDateValue($academicDateRaw);
            $bachelorDate = $this->parseDateValue($bachelorDateRaw);
            $masterDate = $this->parseDateValue($masterDateRaw);
            $phdDate = $this->parseDateValue($phdDateRaw);
            $decisionIssueDate = $this->parseDateValue($decisionIssueDateRaw);
            $decisionEndDate = $this->parseDateValue($decisionEndDateRaw);

            $qualifications = [];
            if ($bachelorSpec !== '' || $bachelorGrade !== '' || $bachelorDate !== null || $bachelorUniversity !== '' || $bachelorCountry !== '') {
                $qualifications[] = [
                    'level_key' => 'bachelor',
                    'level_name' => 'بكالوريوس',
                    'specialization' => $bachelorSpec,
                    'grade' => $bachelorGrade,
                    'graduation_date' => $bachelorDate,
                    'university' => $bachelorUniversity,
                    'country' => $bachelorCountry,
                ];
            }
            if ($masterSpec !== '' || $masterDate !== null || $masterUniversity !== '' || $masterCountry !== '') {
                $qualifications[] = [
                    'level_key' => 'master',
                    'level_name' => 'ماجستير',
                    'specialization' => $masterSpec,
                    'grade' => '',
                    'graduation_date' => $masterDate,
                    'university' => $masterUniversity,
                    'country' => $masterCountry,
                ];
            }
            if ($phdSpec !== '' || $phdDate !== null || $phdUniversity !== '' || $phdCountry !== '') {
                $qualifications[] = [
                    'level_key' => 'phd',
                    'level_name' => 'دكتوراه',
                    'specialization' => $phdSpec,
                    'grade' => '',
                    'graduation_date' => $phdDate,
                    'university' => $phdUniversity,
                    'country' => $phdCountry,
                ];
            }

            $decisionPayload = null;
            if ($decisionNumber !== '' || $decisionType !== '' || $decisionIssueDate !== null) {
                $decisionPayload = [
                    'decision_number' => $decisionNumber !== '' ? $decisionNumber : null,
                    'decision_type' => $decisionType,
                    'issue_date' => $decisionIssueDate,
                    'effective_end_date' => $decisionEndDate,
                    'status_raw' => $decisionStatus,
                    'is_valid' => $this->resolveDecisionValidity($decisionStatus, $decisionEndDate),
                    'statement' => $notes !== '' ? $notes : null,
                ];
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

            $effectiveStatusName = $statusName !== '' ? $statusName : $payrollStatusName;
            $effectiveRankName = $rankName !== '' ? $rankName : $initialRankName;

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
                    'date_of_birth' => $birthDate,
                    'birth_governorate' => $birthGovernorateName !== '' ? $birthGovernorateName : null,
                    'place_of_birth' => $placeOfBirth !== '' ? $placeOfBirth : null,
                    'subtypes' => $subtypes,
                    'is_dual_role' => $isDualRole,
                    'faculty' => $facultyName,
                    'department' => $deptName,
                    'appointing_authority' => $appointingAuthority,
                    'initial_academic_rank' => $initialRankName,
                    'academic_rank' => $effectiveRankName,
                    'appointment_qual_level' => $appointmentQualLevel,
                    'job_position' => $positionName,
                    'payroll_status' => $payrollStatusName,
                    'employment_status' => $effectiveStatusName,
                    'job_title' => $titleName,
                    'job_grade' => $gradeName,
                    'first_appointment_date' => $appointmentDate,
                    'academic_appointment_date' => $academicAppointmentDate,
                    'phone_number' => $phone !== '' ? $phone : null,
                    'specialization' => $specName,
                    'qualifications' => $qualifications,
                    'electronic_file_name' => $electronicFileName !== '' ? $electronicFileName : null,
                    'electronic_file_link' => $electronicFileLink !== '' ? $electronicFileLink : null,
                    'auto_link_file_name' => $autoLinkFileName !== '' ? $autoLinkFileName : null,
                    'decision' => $decisionPayload,
                    'notes' => $notes !== '' ? $notes : null,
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
            'is_academic_schema' => $isAcademicSchema,
            'schema_label' => $schemaLabel,
            'header_row_line' => $headerRowLine,
            'mapped_columns_count' => count($columnMap),
            'stats' => $stats,
            'rows' => $rows,
        ];
    }

    /**
     * تنفيذ الاستيراد النهائي المعتمد داخل معاملة قاعدة بيانات ذرية (يدعم التنفيذ بدفعات لإظهار شريط التقدم).
     *
     * @return array{
     *     created: int,
     *     updated: int,
     *     skipped: int,
     *     warnings: int,
     *     warning_notes: list<string>,
     *     processed?: int,
     *     total?: int,
     *     percent?: int,
     *     done?: bool,
     *     current_name?: string
     * }
     */
    public function commit(string $token, AppUser $user, ?int $chunkLimit = null): array
    {
        if (! Str::isUuid($token)) {
            throw new \InvalidArgumentException('رمز جلسة الاستيراد غير صالح.');
        }

        $isChunked = $chunkLimit !== null && $chunkLimit > 0;
        $path = storage_path('app/private/imports/'.$token.'.json');
        $processingPath = storage_path('app/private/imports/'.$token.'.processing');
        $statePath = storage_path('app/private/imports/'.$token.'.state');
        $lockPath = storage_path('app/private/imports/'.$token.'.lock');
        $lockHandle = null;

        if ($isChunked) {
            if (! file_exists($path)) {
                throw new \RuntimeException('انتهت صلاحية جلسة معاينة الاستيراد أو اكتمل تنفيذها بالفعل.');
            }
            $lockHandle = @fopen($lockPath, 'c');
            if ($lockHandle === false || ! @flock($lockHandle, LOCK_EX | LOCK_NB)) {
                if (is_resource($lockHandle)) {
                    fclose($lockHandle);
                }
                throw new \RuntimeException('جاري تنفيذ دفعة حالية من هذا الاستيراد؛ يرجى الانتظار لحظة.');
            }

            try {
                if (! EncryptionAtRestService::isEncryptedFile($path)) {
                    throw new \RuntimeException('ملف جلسة معاينة الاستيراد غير موثوق أو تالف.');
                }
                $decryptedJson = EncryptionAtRestService::decryptFileContents($path, 'import');
                $data = json_decode($decryptedJson ?: '{}', true);
                if (! is_array($data) || ($data['user_id'] ?? null) !== $user->user_id) {
                    abort(403, 'غير مصرح لك بتنفيذ جلسة استيراد تخص مستخدماً آخر.');
                }
            } catch (\Throwable $e) {
                @flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
                throw $e;
            }
        } else {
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
        }

        $allRows = $data['rows'] ?? [];
        $totalRows = count($allRows);
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $warnings = 0;
        $warningNotes = [];
        $offset = 0;
        $currentName = '';

        if ($isChunked && file_exists($statePath)) {
            $stateJson = EncryptionAtRestService::decryptFileContents($statePath, 'import');
            $state = json_decode($stateJson ?: '{}', true);
            if (is_array($state)) {
                $offset = max(0, (int) ($state['offset'] ?? 0));
                $created = max(0, (int) ($state['created'] ?? 0));
                $updated = max(0, (int) ($state['updated'] ?? 0));
                $skipped = max(0, (int) ($state['skipped'] ?? 0));
                $warnings = max(0, (int) ($state['warnings'] ?? 0));
                $warningNotes = is_array($state['warning_notes'] ?? null) ? array_values($state['warning_notes']) : [];
            }
        }

        $rows = $isChunked
            ? array_slice($allRows, $offset, $chunkLimit)
            : $allRows;
        if (! empty($rows)) {
            $lastPayload = $rows[count($rows) - 1]['payload'] ?? [];
            $currentName = (string) ($lastPayload['full_name_ar'] ?? '');
        }

        $recordWarning = static function (string $msg) use (&$warnings, &$warningNotes): void {
            $warnings++;
            if (count($warningNotes) < 15) {
                $warningNotes[] = $msg;
            }
        };

        try {
            $canCreateMasterData = $user->isSuperAdmin() || $user->hasPermission('master_data.create');
            RealtimeDispatcher::withoutBurst(function () use ($rows, $user, $canCreateMasterData, &$created, &$updated, &$skipped, $recordWarning): void {
                DB::transaction(function () use ($rows, $user, $canCreateMasterData, &$created, &$updated, &$skipped, $recordWarning) {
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
                    /** @var array<string, ?AppointingAuthority> $authorityMemo */
                    $authorityMemo = [];
                    /** @var array<string, ?Country> $countryMemo */
                    $countryMemo = [];
                    /** @var array<string, ?University> $universityMemo */
                    $universityMemo = [];
                    /** @var array<string, ?QualificationLevel> $qualLevelMemo */
                    $qualLevelMemo = [];
                    /** @var array<string, ?QualificationGrade> $qualGradeMemo */
                    $qualGradeMemo = [];
                    /** @var array<string, ?DecisionType> $decisionTypeMemo */
                    $decisionTypeMemo = [];
                    $defaultPosition = JobPosition::where('position_name_ar', 'مثبت')->first()
                        ?? JobPosition::first();
                    $isPgsql = DB::getDriverName() === 'pgsql';
                    $existingNormNames = [];
                    if (! $isPgsql) {
                        foreach (DB::table('employees')->pluck('full_name_ar') as $existingName) {
                            $k = $this->normalizeArabicName((string) $existingName);
                            if ($k !== '') {
                                $existingNormNames[$k] = true;
                            }
                        }
                    }

                    $resolveAuthorityId = function (string $name) use (&$authorityMemo, $canCreateMasterData): ?int {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $authorityMemo)) {
                            $existing = AppointingAuthority::where('name_ar', $name)->first()
                                ?? AppointingAuthority::all()->first(fn (AppointingAuthority $a) => $this->normalizeArabic((string) $a->name_ar) === $key);
                            $authorityMemo[$key] = $existing
                                ?? ($canCreateMasterData
                                    ? AppointingAuthority::firstOrCreate(['name_ar' => $name])
                                    : null);
                        }

                        return $authorityMemo[$key]?->appointing_authority_id;
                    };

                    $resolveQualLevel = function (string $name) use (&$qualLevelMemo): ?QualificationLevel {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $qualLevelMemo)) {
                            $qualLevelMemo[$key] = $this->resolveQualificationLevel($name);
                        }

                        return $qualLevelMemo[$key];
                    };

                    $resolveRankMemo = function (string $name) use (&$rankMemo): ?AcademicRank {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $rankMemo)) {
                            $rankMemo[$key] = $this->resolveAcademicRank($name);
                        }

                        return $rankMemo[$key];
                    };

                    $resolveSpecId = static function (string $name, string $type = 'sub') use (&$specMemo, $canCreateMasterData): ?string {
                        if ($name === '') {
                            return null;
                        }
                        if (! array_key_exists($name, $specMemo)) {
                            $existingSpec = Specialization::where('specialization_name_ar', $name)->first();
                            $specMemo[$name] = $existingSpec
                                ?? ($canCreateMasterData
                                    ? Specialization::create(['specialization_name_ar' => $name, 'specialization_type' => $type])
                                    : null);
                        }

                        return $specMemo[$name]?->specialization_id;
                    };

                    $resolveCountryId = function (string $name) use (&$countryMemo, $canCreateMasterData): ?int {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $countryMemo)) {
                            $shortAliases = [
                                'اليمن' => 'الجمهورية اليمنية',
                                'يمن' => 'الجمهورية اليمنية',
                                'مصر' => 'جمهورية مصر العربية',
                                'الهند' => 'جمهورية الهند',
                                'السعودية' => 'المملكة العربية السعودية',
                                'السعوديه' => 'المملكة العربية السعودية',
                                'الاردن' => 'المملكة الأردنية الهاشمية',
                                'العراق' => 'جمهورية العراق',
                                'سوريا' => 'الجمهورية العربية السورية',
                                'روسيا' => 'روسيا الاتحادية',
                                'المانيا' => 'ألمانيا الاتحادية',
                            ];
                            $targetName = $shortAliases[$key] ?? null;
                            $allCountries = Country::all();
                            $existing = $allCountries->first(fn (Country $c) => $this->normalizeArabic((string) $c->country_name_ar) === $key)
                                ?? ($targetName !== null
                                    ? $allCountries->first(fn (Country $c) => (string) $c->country_name_ar === $targetName)
                                    : null)
                                ?? $allCountries->first(fn (Country $c) => mb_strlen($key) >= 3 && str_contains($this->normalizeArabic((string) $c->country_name_ar), $key));

                            $countryMemo[$key] = $existing
                                ?? ($canCreateMasterData
                                    ? Country::create(['country_name_ar' => $targetName ?? $name, 'is_active' => true])
                                    : null);
                        }

                        return $countryMemo[$key]?->country_id;
                    };

                    $resolveUniversityId = function (string $name, ?int $countryId) use (&$universityMemo, $canCreateMasterData): ?string {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name).'|'.($countryId ?? '');
                        if (! array_key_exists($key, $universityMemo)) {
                            $existing = University::where('university_name_ar', $name)->first();
                            if ($existing) {
                                if ($countryId !== null && empty($existing->country_id)) {
                                    $existing->update(['country_id' => $countryId]);
                                }
                                $universityMemo[$key] = $existing;
                            } elseif ($canCreateMasterData) {
                                $universityMemo[$key] = University::create([
                                    'university_name_ar' => $name,
                                    'country_id' => $countryId,
                                ]);
                            } else {
                                $universityMemo[$key] = null;
                            }
                        }

                        return $universityMemo[$key]?->university_id;
                    };

                    $resolveQualGradeId = function (string $name) use (&$qualGradeMemo): ?int {
                        if ($name === '') {
                            return null;
                        }
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $qualGradeMemo)) {
                            $qualGradeMemo[$key] = $this->resolveQualificationGrade($name);
                        }

                        return $qualGradeMemo[$key]?->qualification_grade_id;
                    };

                    $resolveDecisionTypeId = function (string $name) use (&$decisionTypeMemo): ?int {
                        $key = $this->normalizeArabic($name);
                        if (! array_key_exists($key, $decisionTypeMemo)) {
                            $decisionTypeMemo[$key] = $this->resolveDecisionType($name);
                        }

                        return $decisionTypeMemo[$key]?->decision_type_id;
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
                            $authorityId = $resolveAuthorityId((string) ($p['appointing_authority'] ?? ''));
                            $appointmentQualLevelId = $resolveQualLevel((string) ($p['appointment_qual_level'] ?? ''))?->qualification_level_id;

                            $statusObj = $resolveStatusMemo((string) ($p['employment_status'] ?? ''));
                            $isActive = $statusObj ? (bool) $statusObj->is_active_status : true;

                            $dobToSave = $p['date_of_birth'] ?? $employee->date_of_birth;
                            $faToSave = $p['first_appointment_date'] ?? $employee->first_appointment_date;
                            if ($dobToSave && $faToSave) {
                                try {
                                    $dobStr = $dobToSave instanceof CarbonInterface ? $dobToSave->toDateString() : (string) $dobToSave;
                                    $faStr = $faToSave instanceof CarbonInterface ? $faToSave->toDateString() : (string) $faToSave;
                                    if ($dobStr > today()->toDateString() || $faStr < Carbon::parse($dobStr)->addYears(18)->toDateString()) {
                                        $dobToSave = $employee->date_of_birth;
                                        $recordWarning("صف {$row['line']} ({$p['full_name_ar']}): تجاهل تاريخ الميلاد المتعارض مع تاريخ التعيين.");
                                    }
                                } catch (\Throwable) {
                                }
                            }

                            $birthGovernorateId = $this->resolveBirthGovernorateId($p['birth_governorate'] ?? null, $p['place_of_birth'] ?? null);

                            $candidateValues = [
                                'full_name_ar' => $p['full_name_ar'],
                                'national_id' => $p['national_id'] ?? $employee->national_id,
                                'gender' => $p['gender'],
                                'date_of_birth' => $dobToSave,
                                'birth_governorate_id' => $birthGovernorateId ?? $employee->birth_governorate_id,
                                'place_of_birth' => $p['place_of_birth'] ?? $employee->place_of_birth,
                                'phone_number' => $p['phone_number'] ?? $employee->phone_number,
                                'first_appointment_date' => $faToSave,
                                'appointing_authority_id' => $authorityId ?? $employee->appointing_authority_id,
                                'appointment_qual_level_id' => $appointmentQualLevelId ?? $employee->appointment_qual_level_id,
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

                            $employee->update($candidateValues);

                            $this->syncSubtypes($employee, $p['subtypes'], $p['first_appointment_date'], $p);
                            if (in_array('academic', $p['subtypes'], true)) {
                                $this->syncAcademicRanks(
                                    $employee,
                                    (string) ($p['initial_academic_rank'] ?? ''),
                                    (string) ($p['academic_rank'] ?? ''),
                                    $p['academic_appointment_date'] ?? $p['first_appointment_date'] ?? now()->toDateString(),
                                    $resolveRankMemo,
                                    $p['qualifications'] ?? []
                                );
                            }
                            $this->syncQualifications(
                                $employee,
                                is_array($p['qualifications'] ?? null) ? $p['qualifications'] : [],
                                $resolveQualLevel,
                                $resolveSpecId,
                                $resolveCountryId,
                                $resolveUniversityId,
                                $resolveQualGradeId,
                                true,
                                $recordWarning,
                                (int) ($row['line'] ?? 0)
                            );
                            if (is_array($p['decision'] ?? null)) {
                                $this->syncLastDecision(
                                    $employee,
                                    $p['decision'],
                                    $resolveDecisionTypeId,
                                    $p['electronic_file_name'] ?? null
                                );
                            }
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
                            } elseif ($rawEmpNum !== '') {
                                if (! preg_match('/^[A-Za-z0-9_-]{1,50}$/', $rawEmpNum)) {
                                    $skipped++;

                                    continue;
                                }
                                if (DB::table('employees')->whereRaw('LOWER(TRIM(employee_number)) = ?', [mb_strtolower($rawEmpNum)])->exists()) {
                                    $skipped++;
                                    $recordWarning("صف {$row['line']} ({$p['full_name_ar']}): تم التخطي لأن الرقم الوظيفي ({$rawEmpNum}) مسجل مسبقاً.");

                                    continue;
                                }
                            }

                            $fullNameForCheck = (string) ($p['full_name_ar'] ?? '');
                            $normNameForCheck = $this->normalizeArabicName($fullNameForCheck);
                            $nameAlreadyExists = $normNameForCheck !== '' && (
                                $isPgsql
                                    ? DB::table('employees')
                                        ->whereRaw('uas_normalize_ar(full_name_ar::text) = uas_normalize_ar(?)', [$fullNameForCheck])
                                        ->exists()
                                    : isset($existingNormNames[$normNameForCheck])
                            );
                            if ($nameAlreadyExists) {
                                $skipped++;
                                $recordWarning("صف {$row['line']} ({$fullNameForCheck}): تم التخطي لأن الاسم مسجل مسبقاً في قاعدة البيانات.");

                                continue;
                            }

                            $specId = $resolveSpecId((string) ($p['specialization'] ?? ''));

                            $statusObj = $resolveStatusMemo((string) ($p['employment_status'] ?? ''));

                            $empNumber = ($isHourlyImport || $rawEmpNum === '') ? null : $rawEmpNum;
                            $requiresAccreditation = ! $user->isSuperAdmin();

                            $authorityName = trim((string) (
                                ($p['appointing_authority'] ?? '') !== ''
                                    ? $p['appointing_authority']
                                    : ($p['faculty'] !== '' ? $p['faculty'] : $rootUnit->unit_name_ar)
                            ));
                            $authorityId = $resolveAuthorityId($authorityName);
                            $appointmentQualLevelId = $resolveQualLevel((string) ($p['appointment_qual_level'] ?? ''))?->qualification_level_id;

                            $startDate = $p['first_appointment_date'] ?? $p['academic_appointment_date'] ?? now()->toDateString();
                            $academicStartDate = $p['academic_appointment_date'] ?? $startDate;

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

                            $dobForCreate = $p['date_of_birth'] ?? null;
                            if ($dobForCreate !== null) {
                                try {
                                    if ($dobForCreate > today()->toDateString() || $startDate < Carbon::parse($dobForCreate)->addYears(18)->toDateString()) {
                                        $recordWarning("صف {$row['line']} ({$p['full_name_ar']}): تم تجاوز تاريخ الميلاد ({$dobForCreate}) لتعارضه مع تاريخ التعيين ({$startDate}).");
                                        $dobForCreate = null;
                                    }
                                } catch (\Throwable) {
                                    $dobForCreate = null;
                                }
                            }

                            $birthGovernorateId = $this->resolveBirthGovernorateId($p['birth_governorate'] ?? null, $p['place_of_birth'] ?? null);

                            $employee = Employee::create([
                                'employee_number' => $empNumber,
                                'national_id' => $p['national_id'],
                                'full_name_ar' => $p['full_name_ar'],
                                'gender' => $p['gender'],
                                'date_of_birth' => $dobForCreate,
                                'birth_governorate_id' => $birthGovernorateId,
                                'place_of_birth' => $p['place_of_birth'] ?? null,
                                'phone_number' => $p['phone_number'],
                                'first_appointment_date' => $startDate,
                                'appointing_authority_id' => $authorityId,
                                'appointment_qual_level_id' => $appointmentQualLevelId,
                                'exact_specialization_id' => $specId,
                            ]);
                            if (! $isPgsql && $normNameForCheck !== '') {
                                $existingNormNames[$normNameForCheck] = true;
                            }

                            $this->syncSubtypes($employee, $p['subtypes'], $startDate, $p);

                            EmployeeUnitAssignment::create([
                                'employee_id' => $employee->employee_id,
                                'organizational_unit_id' => $unitId,
                                'start_date' => $startDate,
                                'is_primary_unit' => true,
                            ]);

                            if (in_array('academic', $p['subtypes'], true)) {
                                $this->syncAcademicRanks(
                                    $employee,
                                    (string) ($p['initial_academic_rank'] ?? ''),
                                    (string) ($p['academic_rank'] ?? ''),
                                    $academicStartDate,
                                    $resolveRankMemo,
                                    $p['qualifications'] ?? []
                                );
                            }

                            $this->syncQualifications(
                                $employee,
                                is_array($p['qualifications'] ?? null) ? $p['qualifications'] : [],
                                $resolveQualLevel,
                                $resolveSpecId,
                                $resolveCountryId,
                                $resolveUniversityId,
                                $resolveQualGradeId,
                                false,
                                $recordWarning,
                                (int) ($row['line'] ?? 0)
                            );

                            if (is_array($p['decision'] ?? null)) {
                                $this->syncLastDecision(
                                    $employee,
                                    $p['decision'],
                                    $resolveDecisionTypeId,
                                    $p['electronic_file_name'] ?? null
                                );
                            }

                            if ($p['job_position'] !== '') {
                                $posKey = (string) $p['job_position'];
                                if (! array_key_exists($posKey, $positionMemo)) {
                                    $existingPos = JobPosition::where('position_name_ar', $posKey)->first();
                                    $positionMemo[$posKey] = $existingPos
                                        ?? ($canCreateMasterData
                                            ? JobPosition::create(['position_name_ar' => $posKey])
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
                                            ? JobTitle::create(['title_name_ar' => $titleKey])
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
                                ]);
                            }

                            if ($gradeObj && in_array('administrative', $p['subtypes'], true)) {
                                AdministrativeGradeHistory::create([
                                    'employee_id' => $employee->employee_id,
                                    'job_grade_id' => $gradeObj->job_grade_id,
                                    'start_date' => $startDate,
                                ]);
                            }

                            $created++;
                        } else {
                            $skipped++;
                        }
                    }
                });
            });
        } catch (\Throwable $e) {
            if ($isChunked) {
                if (is_resource($lockHandle)) {
                    @flock($lockHandle, LOCK_UN);
                    fclose($lockHandle);
                }
            } else {
                @rename($processingPath, $path);
            }
            throw $e;
        }

        $nextOffset = $isChunked ? min($totalRows, $offset + count($rows)) : $totalRows;
        $isDone = ! $isChunked || $nextOffset >= $totalRows;

        if ($isChunked && ! $isDone) {
            $stateJson = json_encode([
                'offset' => $nextOffset,
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'warnings' => $warnings,
                'warning_notes' => $warningNotes,
            ], JSON_UNESCAPED_UNICODE);
            file_put_contents(
                $statePath,
                EncryptionAtRestService::encryptBytes((string) $stateJson, 'import'),
                LOCK_EX
            );
            if (is_resource($lockHandle)) {
                @flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'warnings' => $warnings,
                'warning_notes' => $warningNotes,
                'processed' => $nextOffset,
                'total' => $totalRows,
                'percent' => $totalRows > 0 ? (int) min(99, round(($nextOffset / $totalRows) * 100)) : 100,
                'done' => false,
                'current_name' => $currentName,
            ];
        }

        if ($isChunked) {
            @unlink($path);
            @unlink($statePath);
            if (is_resource($lockHandle)) {
                @flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            @unlink($lockPath);
        } else {
            @unlink($processingPath);
        }

        AuditLogService::log('EMPLOYEE_EXCEL_IMPORT', 'employees', null, null, [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'warnings' => $warnings,
        ]);
        StaffConstants::clearStatsCache();

        if (($created + $updated) > 0) {
            if ($user->isSuperAdmin()) {
                RealtimeDispatcher::dispatch(new SidebarTabUpdated('employees', (string) $user->user_id));
            } else {
                RealtimeDispatcher::dispatch(new SidebarTabUpdated('change_requests', (string) $user->user_id));
            }
            RealtimeDispatcher::dispatch(new SidebarTabUpdated('dashboard', (string) $user->user_id));
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'warnings' => $warnings,
            'warning_notes' => $warningNotes,
            'processed' => $totalRows,
            'total' => $totalRows,
            'percent' => 100,
            'done' => true,
            'current_name' => $currentName,
        ];
    }

    /**
     * تحديد صف الترويسات الحقيقي تلقائياً (يدعم الملفات ذات صف ترويسة واحد أو 3 صفوف مجمعة).
     *
     * @param  array<int, array<int, string>>  $allRows
     * @return array{index: int, headers: array<int, string>, dataRows: array<int, array<int, string>>}
     */
    private function locateHeaderRow(array $allRows): array
    {
        if (empty($allRows)) {
            return ['index' => 0, 'headers' => [], 'dataRows' => []];
        }

        $bestIdx = 0;
        $bestScore = -1;
        $limit = min(10, count($allRows));

        for ($i = 0; $i < $limit; $i++) {
            $maps = $this->mapHeaderIndexesAll($allRows[$i]);
            $score = count($maps['first']);
            if (isset($maps['first']['full_name_ar'])) {
                $score += 5;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIdx = $i;
            }
        }

        return [
            'index' => $bestIdx,
            'headers' => $allRows[$bestIdx],
            'dataRows' => array_slice($allRows, $bestIdx + 1),
        ];
    }

    /**
     * @param  array<int, string>  $rawHeaders
     * @return array{first: array<string, int>, all: array<string, list<int>>}
     */
    private function mapHeaderIndexesAll(array $rawHeaders): array
    {
        $normalized = array_map(fn ($h) => $this->normalizeHeader($h), $rawHeaders);
        $first = [];
        $all = [];

        foreach (self::HEADER_ALIASES as $field => $aliases) {
            $matches = [];
            foreach ($aliases as $alias) {
                $target = $this->normalizeHeader($alias);
                foreach ($normalized as $colIdx => $cell) {
                    if ($cell !== '' && $cell === $target && ! in_array((int) $colIdx, $matches, true)) {
                        $matches[] = (int) $colIdx;
                    }
                }
            }
            if (! empty($matches)) {
                sort($matches);
                $first[$field] = $matches[0];
                $all[$field] = $matches;
            }
        }

        return ['first' => $first, 'all' => $all];
    }

    private function normalizeHeader(string $header): string
    {
        return $this->normalizeArabic($header);
    }

    private function normalizeArabic(string $value): string
    {
        $s = $this->normalizeDigits(trim($value));
        $s = str_replace(['ـ', "\u{200F}", "\u{200E}", "\u{00A0}"], ['', '', '', ' '], $s);
        $s = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $s);
        $s = str_replace('ة', 'ه', $s);
        $s = str_replace('ى', 'ي', $s);
        $s = preg_replace('/\s*\/\s*/u', '/', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        return mb_strtolower(trim($s));
    }

    /**
     * تطبيع مطابق تماماً لدالة PostgreSQL `uas_normalize_ar(text)` وفهرس التفرد `uq_employees_full_name_ar_norm`.
     */
    private function normalizeArabicName(string $value): string
    {
        $s = mb_strtolower($value);
        // إزالة التطويل والتشكيل وعلامات الضبط (CHR 1600, 1611..1631, 1648)
        $s = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $s) ?? $s;
        $s = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $s);
        $s = str_replace('ة', 'ه', $s);
        $s = str_replace('ى', 'ي', $s);
        $s = $this->normalizeDigits($s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        return trim($s);
    }

    private function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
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

            $academicDate = $payload['academic_appointment_date'] ?? $date;
            $academic = AcademicStaff::firstOrCreate(
                ['employee_id' => $employee->employee_id],
                ['academic_appointment_date' => $academicDate]
            );
            if (! empty($payload['academic_appointment_date']) && $academic->academic_appointment_date?->toDateString() !== $payload['academic_appointment_date']) {
                $academic->update(['academic_appointment_date' => $payload['academic_appointment_date']]);
            }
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
            return EmploymentStatus::defaultActive();
        }

        $norm = $this->normalizeArabic($statusRaw);
        $existing = EmploymentStatus::all()->first(
            fn (EmploymentStatus $st) => $this->normalizeArabic((string) $st->status_name_ar) === $norm
        );
        if ($existing) {
            return $existing;
        }

        return EmploymentStatus::firstOrCreate(['status_name_ar' => $statusRaw]);
    }

    private function syncAcademicRanks(
        Employee $employee,
        string $initialRankName,
        string $currentRankName,
        string $initialStartDate,
        callable $resolveRankMemo,
        array $qualifications = []
    ): void {
        $initialRank = $resolveRankMemo($initialRankName);
        $currentRank = $resolveRankMemo($currentRankName);

        if ($initialRank) {
            AcademicRankHistory::firstOrCreate([
                'employee_id' => $employee->employee_id,
                'academic_rank_id' => $initialRank->academic_rank_id,
                'start_date' => $initialStartDate,
            ]);
        }

        if ($currentRank && (! $initialRank || $currentRank->academic_rank_id !== $initialRank->academic_rank_id)) {
            $currentDate = $initialStartDate;
            if ($initialRank) {
                $phdDate = collect($qualifications)->firstWhere('level_key', 'phd')['graduation_date'] ?? null;
                $masterDate = collect($qualifications)->firstWhere('level_key', 'master')['graduation_date'] ?? null;
                $candidateDate = $phdDate ?: ($masterDate ?: now()->toDateString());
                if ($candidateDate <= $initialStartDate) {
                    $candidateDate = Carbon::parse($initialStartDate)->addDay()->toDateString();
                }
                $currentDate = $candidateDate;
            }

            AcademicRankHistory::firstOrCreate([
                'employee_id' => $employee->employee_id,
                'academic_rank_id' => $currentRank->academic_rank_id,
                'start_date' => $currentDate,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $qualifications
     */
    private function syncQualifications(
        Employee $employee,
        array $qualifications,
        callable $resolveQualLevel,
        callable $resolveSpecId,
        callable $resolveCountryId,
        callable $resolveUniversityId,
        callable $resolveQualGradeId,
        bool $isUpdate,
        ?callable $recordWarning = null,
        int $lineNumber = 0
    ): void {
        if (empty($qualifications)) {
            return;
        }

        // ترتيب المؤهلات تصاعدياً حسب level_order لتلبية قيد التسلسل الهرمي في PostgreSQL
        $resolvedItems = [];
        foreach ($qualifications as $q) {
            $level = $resolveQualLevel((string) ($q['level_name'] ?? ''));
            if (! $level) {
                continue;
            }
            $resolvedItems[] = ['raw' => $q, 'level' => $level];
        }
        usort($resolvedItems, static fn (array $a, array $b): int => ((int) ($a['level']->level_order ?? 999)) <=> ((int) ($b['level']->level_order ?? 999)));

        // ضمان وجود المؤهل المتطلب السابق (بكالوريوس/ماجستير فارغ) إن غاب في ملف الإكسل حتى لا يُفقد المؤهل الأعلى الفعلي
        $ensurePrerequisites = function (QualificationLevel $level) use (&$ensurePrerequisites, $employee, $recordWarning, $lineNumber): void {
            if ($level->level_order === null || $level->prerequisite_level_id === null) {
                return;
            }
            $prereq = QualificationLevel::find($level->prerequisite_level_id);
            if (! $prereq || $prereq->level_order === null) {
                return;
            }
            $hasSatisfying = EmployeeQualification::where('employee_id', $employee->employee_id)
                ->join('qualification_levels', 'qualification_levels.qualification_level_id', '=', 'employee_qualifications.qualification_level_id')
                ->whereNotNull('qualification_levels.level_order')
                ->where('qualification_levels.level_order', '>=', $prereq->level_order)
                ->where('qualification_levels.level_order', '<', $level->level_order)
                ->exists();

            if (! $hasSatisfying) {
                $ensurePrerequisites($prereq);
                EmployeeQualification::create([
                    'employee_id' => $employee->employee_id,
                    'qualification_level_id' => $prereq->qualification_level_id,
                    'specialization_id' => null,
                    'university_id' => null,
                    'qualification_grade_id' => null,
                    'graduation_date' => null,
                ]);
                if ($recordWarning) {
                    $recordWarning("صف {$lineNumber} ({$employee->full_name_ar}): تم إضافة سجل ({$prereq->level_name_ar}) فارغ كمتطلب سابق لتسجيل ({$level->level_name_ar}).");
                }
            }
        };

        foreach ($resolvedItems as $item) {
            $q = $item['raw'];
            /** @var QualificationLevel $level */
            $level = $item['level'];

            $specType = ($q['level_key'] ?? '') === 'bachelor' ? 'general' : 'sub';
            $specId = $resolveSpecId((string) ($q['specialization'] ?? ''), $specType);
            $countryId = $resolveCountryId((string) ($q['country'] ?? ''));
            $universityId = $resolveUniversityId((string) ($q['university'] ?? ''), $countryId);
            $gradeId = $resolveQualGradeId((string) ($q['grade'] ?? ''));
            $gradDate = $q['graduation_date'] ?? null;

            $ensurePrerequisites($level);

            if ($isUpdate) {
                $existing = EmployeeQualification::where('employee_id', $employee->employee_id)
                    ->where('qualification_level_id', $level->qualification_level_id)
                    ->first();

                if ($existing) {
                    try {
                        DB::transaction(function () use ($existing, $specId, $universityId, $gradeId, $gradDate): void {
                            $existing->update([
                                'specialization_id' => $specId ?? $existing->specialization_id,
                                'university_id' => $universityId ?? $existing->university_id,
                                'qualification_grade_id' => $gradeId ?? $existing->qualification_grade_id,
                                'graduation_date' => $gradDate ?? $existing->graduation_date,
                            ]);
                        });
                    } catch (\Throwable $e) {
                        if ($gradDate !== null && str_contains($e->getMessage(), 'يتعارض زمنياً')) {
                            $existing->update([
                                'specialization_id' => $specId ?? $existing->specialization_id,
                                'university_id' => $universityId ?? $existing->university_id,
                                'qualification_grade_id' => $gradeId ?? $existing->qualification_grade_id,
                            ]);
                            if ($recordWarning) {
                                $recordWarning("صف {$lineNumber} ({$employee->full_name_ar}): تم تجاهل تاريخ تخرج ({$level->level_name_ar}: {$gradDate}) لتعارضه زمنياً مع مؤهل آخر.");
                            }
                        } else {
                            throw $e;
                        }
                    }

                    continue;
                }
            }

            try {
                DB::transaction(function () use ($employee, $level, $specId, $universityId, $gradeId, $gradDate): void {
                    EmployeeQualification::create([
                        'employee_id' => $employee->employee_id,
                        'qualification_level_id' => $level->qualification_level_id,
                        'specialization_id' => $specId,
                        'university_id' => $universityId,
                        'qualification_grade_id' => $gradeId,
                        'graduation_date' => $gradDate,
                    ]);
                });
            } catch (\Throwable $e) {
                if ($gradDate !== null && str_contains($e->getMessage(), 'يتعارض زمنياً')) {
                    EmployeeQualification::create([
                        'employee_id' => $employee->employee_id,
                        'qualification_level_id' => $level->qualification_level_id,
                        'specialization_id' => $specId,
                        'university_id' => $universityId,
                        'qualification_grade_id' => $gradeId,
                        'graduation_date' => null,
                    ]);
                    if ($recordWarning) {
                        $recordWarning("صف {$lineNumber} ({$employee->full_name_ar}): تم حفظ ({$level->level_name_ar}) دون تاريخ التخرج ({$gradDate}) لتعارضه زمنياً مع مؤهل آخر.");
                    }
                } else {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $decisionData
     */
    private function syncLastDecision(
        Employee $employee,
        array $decisionData,
        callable $resolveDecisionTypeId,
        ?string $electronicFileName = null
    ): void {
        $typeId = $resolveDecisionTypeId((string) ($decisionData['decision_type'] ?? ''));
        if (! $typeId) {
            return;
        }

        $decisionNumber = trim((string) ($decisionData['decision_number'] ?? ''));
        $issueDate = $decisionData['issue_date'] ?? null;
        $endDate = $decisionData['effective_end_date'] ?? null;
        $isValid = (bool) ($decisionData['is_valid'] ?? true);
        $statement = $decisionData['statement'] ?? null;

        $existing = null;
        if ($decisionNumber !== '') {
            $existing = $employee->decisions()
                ->where('decision_number', $decisionNumber)
                ->first();
        }

        if ($existing) {
            $existing->update([
                'decision_type_id' => $typeId,
                'issue_date' => $issueDate ?? $existing->issue_date,
                'effective_start_date' => $issueDate ?? $existing->effective_start_date,
                'effective_end_date' => $endDate ?? $existing->effective_end_date,
                'is_valid' => $isValid,
                'statement' => $statement ?? $existing->statement,
            ]);
            $decision = $existing;
        } else {
            $decision = EmployeeDecision::create([
                'decision_type_id' => $typeId,
                'decision_number' => $decisionNumber !== '' ? $decisionNumber : null,
                'issue_date' => $issueDate,
                'effective_start_date' => $issueDate,
                'effective_end_date' => $endDate,
                'is_valid' => $isValid,
                'statement' => $statement,
                'is_active' => true,
            ]);

            $decision->employees()->syncWithoutDetaching([
                $employee->employee_id => ['is_primary' => true],
            ]);
        }

        // تلبية قيد قاعدة البيانات (trg_require_document_for_decision) بإنشاء سجل مرجعي ورقي للقرار المستورد بانتظار رفع النسخة الرقمية
        if (! Document::where('decision_id', $decision->decision_id)->exists()) {
            $typeLabel = trim((string) ($decisionData['decision_type'] ?? ''));
            $normType = $this->normalizeArabic($typeLabel);
            $docTypeName = (str_contains($normType, 'ايفاد') || str_contains($normType, 'تفرغ') || str_contains($normType, 'تمديد'))
                ? 'قرار الإيفاد والتفرغ الدراسي'
                : (str_contains($normType, 'ترقيه')
                    ? 'أصل قرار الترقية العلمية'
                    : (str_contains($normType, 'تعيين')
                        ? 'أصل قرار التعيين بالجامعة'
                        : 'قرار إداري رسمي'));

            $docType = DocumentType::where('type_name_ar', $docTypeName)->first()
                ?? DocumentType::where('type_name_ar', 'قرار إداري رسمي')->first()
                ?? DocumentType::first();

            if ($docType) {
                $docTitle = $electronicFileName
                    ? trim($electronicFileName)
                    : trim('مرجع قرار مستورد'.($decisionNumber !== '' ? " رقم {$decisionNumber}" : '').($typeLabel !== '' ? " ({$typeLabel})" : ''));

                Document::create([
                    'employee_id' => $employee->employee_id,
                    'document_type_id' => $docType->document_type_id,
                    'decision_id' => $decision->decision_id,
                    'document_title' => $docTitle,
                    'document_date' => $issueDate,
                    'is_confidential' => false,
                    'is_active' => true,
                ]);
            }
        }
    }

    private function resolveQualificationLevel(string $raw): ?QualificationLevel
    {
        $norm = $this->normalizeArabic($raw);
        if ($norm === '') {
            return null;
        }

        $all = QualificationLevel::all();
        $exact = $all->first(fn (QualificationLevel $l) => $this->normalizeArabic((string) $l->level_name_ar) === $norm);
        if ($exact) {
            return $exact;
        }

        if (str_contains($norm, 'دكتوراه مهنيه')) {
            return $all->first(fn (QualificationLevel $l) => str_contains((string) $l->level_name_ar, 'دكتوراه مهنية'));
        }
        if (str_contains($norm, 'دكتوراه') || $norm === 'دك') {
            return $all->first(fn (QualificationLevel $l) => (string) $l->level_name_ar === 'دكتوراه');
        }
        if (str_contains($norm, 'بورد')) {
            return $all->first(fn (QualificationLevel $l) => str_contains((string) $l->level_name_ar, 'بورد'));
        }
        if (str_contains($norm, 'ماجستير') || $norm === 'مج') {
            return $all->first(fn (QualificationLevel $l) => (string) $l->level_name_ar === 'ماجستير');
        }
        if (str_contains($norm, 'دبلوم عال')) {
            return $all->first(fn (QualificationLevel $l) => str_contains((string) $l->level_name_ar, 'دبلوم عالي'));
        }
        if (str_contains($norm, 'بكالوريوس') || str_contains($norm, 'ليسانس') || $norm === 'بك') {
            return $all->first(fn (QualificationLevel $l) => (string) $l->level_name_ar === 'بكالوريوس');
        }
        if (str_contains($norm, 'دبلوم')) {
            return $all->first(fn (QualificationLevel $l) => str_contains((string) $l->level_name_ar, 'دبلوم بعد الثانوية'));
        }
        if (str_contains($norm, 'ثانوي')) {
            return $all->first(fn (QualificationLevel $l) => str_contains((string) $l->level_name_ar, 'ثانوية'));
        }

        return null;
    }

    private function resolveQualificationGrade(string $raw): ?QualificationGrade
    {
        $norm = $this->normalizeArabic($raw);
        if ($norm === '') {
            return null;
        }

        $all = QualificationGrade::all();
        $exact = $all->first(fn (QualificationGrade $g) => $this->normalizeArabic((string) $g->grade_name_ar) === $norm);
        if ($exact) {
            return $exact;
        }

        if (str_contains($norm, 'مرتبه الشرف') || str_contains($norm, 'الشرف')) {
            return $all->first(fn (QualificationGrade $g) => str_contains((string) $g->grade_name_ar, 'الشرف'));
        }
        if (str_contains($norm, 'ممتاز')) {
            return $all->first(fn (QualificationGrade $g) => (string) $g->grade_name_ar === 'ممتاز');
        }
        if (str_contains($norm, 'جيد جدا')) {
            return $all->first(fn (QualificationGrade $g) => str_contains((string) $g->grade_name_ar, 'جيد جداً'));
        }
        if (str_contains($norm, 'جيد')) {
            return $all->first(fn (QualificationGrade $g) => (string) $g->grade_name_ar === 'جيد');
        }
        if (str_contains($norm, 'مقبول')) {
            return $all->first(fn (QualificationGrade $g) => (string) $g->grade_name_ar === 'مقبول');
        }

        return null;
    }

    private function resolveDecisionType(string $raw): ?DecisionType
    {
        $all = DecisionType::all();
        $norm = $this->normalizeArabic($raw);
        if ($norm !== '') {
            $exact = $all->first(fn (DecisionType $d) => $this->normalizeArabic((string) $d->type_name_ar) === $norm);
            if ($exact) {
                return $exact;
            }

            $keywordMap = [
                'انهاء ايفاد' => 'قرار إنهاء إيفاد',
                'تمديد' => 'قرار إيفاد للدراسة',
                'ايفاد' => 'قرار إيفاد للدراسة',
                'ابتعاث' => 'قرار إيفاد للدراسة',
                'تفرغ' => 'قرار تفرغ علمي',
                'اجازه' => 'قرار إجازة بدون راتب',
                'ترقيه' => 'قرار ترقية علمية',
                'تعيين' => 'قرار تعيين رسمي',
                'تعين' => 'قرار تعيين رسمي',
                'تثبيت' => 'قرار تثبيت وظيفي',
                'تكليف' => 'قرار تكليف إداري',
                'ندب' => 'قرار ندب أو إعارة',
                'اعاره' => 'قرار ندب أو إعارة',
                'نقل' => 'قرار نقل وظيفي',
                'تسويه' => 'قرار تسوية وظيفية',
                'فصل' => 'قرار فصل / إنهاء خدمة',
                'انهاء خدمه' => 'قرار فصل / إنهاء خدمة',
                'تقاعد' => 'قرار فصل / إنهاء خدمة',
                'عقد' => 'عقد عمل بالساعات',
                'لجان' => 'قرار تشكيل لجان',
                'لجنه' => 'قرار تشكيل لجان',
            ];

            foreach ($keywordMap as $needle => $targetName) {
                if (str_contains($norm, $needle)) {
                    $found = $all->first(fn (DecisionType $d) => (string) $d->type_name_ar === $targetName);
                    if ($found) {
                        return $found;
                    }
                }
            }
        }

        return $all->first(fn (DecisionType $d) => (string) $d->type_name_ar === 'أخرى') ?? $all->first();
    }

    private function resolveDecisionValidity(string $rawStatus, ?string $endDate): bool
    {
        $norm = $this->normalizeArabic($rawStatus);
        if ($norm === '') {
            return true;
        }

        if (str_contains($norm, 'غير سار') || str_contains($norm, 'ملغ') || str_contains($norm, 'لاغي') || str_contains($norm, 'موقوف') || in_array($norm, ['0', 'لا', 'false'], true)) {
            return false;
        }

        if (str_contains($norm, 'منته')) {
            // إذا كان هناك تاريخ انتهاء في الماضي يُحفظ سارياً ليعرض النظام تلقائياً "منتهي المدة"
            if ($endDate !== null && $endDate < today()->toDateString()) {
                return true;
            }

            return false;
        }

        return true;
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
            return AcademicRank::where('rank_name_ar', 'أستاذ مشارك')->first();
        }
        if (str_contains($rankRaw, 'مساعد')) {
            return AcademicRank::where('rank_name_ar', 'أستاذ مساعد')->first();
        }
        if (str_contains($rankRaw, 'استاذ') || str_contains($rankRaw, 'أستاذ')) {
            return AcademicRank::where('rank_name_ar', 'أستاذ')->first();
        }
        if (str_contains($rankRaw, 'مدرس')) {
            return AcademicRank::where('rank_name_ar', 'مدرس')->first();
        }
        if (str_contains($rankRaw, 'معيد')) {
            return AcademicRank::where('rank_name_ar', 'معيد')->first();
        }

        return AcademicRank::first();
    }

    private function parseDateValue(string $raw): ?string
    {
        $clean = $this->normalizeDigits(trim($raw));
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^\d{4}$/', $clean)) {
            return $clean.'-01-01';
        }

        // دعم التواريخ الناقصة في ملفات الإكسل القديمة مثل "2012/ /"
        if (preg_match('/^(\d{4})[\/\-\s]+$/', $clean, $m)) {
            return $m[1].'-01-01';
        }

        // دعم الصيغ اليومية العربية الشائعة DD/MM/YYYY أو DD-MM-YYYY
        $normalized = str_replace('/', '-', $clean);
        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $normalized, $m)) {
            try {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($normalized)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveBirthGovernorateId(?string $governorateName, ?string $placeOfBirth): ?int
    {
        $candidates = array_filter([
            trim((string) $governorateName),
            trim((string) $placeOfBirth),
        ]);
        if (empty($candidates)) {
            return null;
        }

        $normalize = static function (string $value): string {
            $s = trim($value);
            $s = str_replace(['ـ', "\u{200F}", "\u{200E}"], '', $s);
            $s = str_replace(['أ', 'إ', 'آ'], 'ا', $s);
            $s = str_replace('ة', 'ه', $s);
            $s = str_replace('ى', 'ي', $s);

            return preg_replace('/\s+/u', ' ', $s) ?? $s;
        };

        $aliases = [
            'الامانه' => 'امانه العاصمه',
            'امانه' => 'امانه العاصمه',
            'سقطري' => 'ارخبيل سقطري',
            'سقطرة' => 'ارخبيل سقطري',
        ];

        $govs = ReferenceCacheService::governorates();
        $map = [];
        foreach ($govs as $gov) {
            $map[$normalize((string) $gov->name_ar)] = (int) $gov->governorate_id;
        }

        foreach ($candidates as $raw) {
            $norm = $normalize($raw);
            if (isset($map[$norm])) {
                return $map[$norm];
            }
            if (isset($aliases[$norm]) && isset($map[$aliases[$norm]])) {
                return $map[$aliases[$norm]];
            }
            if (preg_match('/^([^-–—\/]+?)\s*[-–—\/]\s*.+$/u', $raw, $m)) {
                $prefix = $normalize($m[1]);
                if (isset($map[$prefix])) {
                    return $map[$prefix];
                }
                if (isset($aliases[$prefix]) && isset($map[$aliases[$prefix]])) {
                    return $map[$aliases[$prefix]];
                }
            }
        }

        return null;
    }
}
