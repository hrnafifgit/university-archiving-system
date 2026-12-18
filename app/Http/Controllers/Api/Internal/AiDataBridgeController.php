<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Document;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\UnitType;
use App\Services\AiAnalyticsService;
use App\Services\ArabicSearchService;
use App\Services\OperationalAlertService;
use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * جسر قراءة بيانات AI الداخلي. بوابة AI الداخلية هي شرط الصلاحية لهذا الجسر.
 */
class AiDataBridgeController extends Controller
{
    public function __construct(
        protected StatisticsService $statisticsService,
        protected OperationalAlertService $alertService,
        protected AiAnalyticsService $analyticsService,
    ) {}

    private function aiUser(Request $request): AppUser
    {
        /** @var AppUser $user */
        $user = $request->attributes->get('ai_user');

        return $user;
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $unitName = trim((string) $request->query('unit_name', ''));

        $collegeId = null;
        if ($unitName !== '') {
            $unit = $this->findUnitByName($unitName, $user);
            if (! $unit) {
                return response()->json([
                    'ok' => true,
                    'summary' => "لم يتم العثور على وحدة تنظيمية مطابقة للاسم '{$unitName}' ضمن نطاق صلاحيتك.",
                    'total_employees' => 0,
                ]);
            }
            $collegeId = $unit->organizational_unit_id;
        }

        $filters = [
            'college_id' => $collegeId,
            'scope_unit_ids' => $user->accessibleUnitIds(),
            'allowed_staff_types' => $user->effectiveStaffTypes(),
            'data_domain' => (string) ($user->data_domain ?? 'all'),
            'employee_id' => $user->isSelfOnly() ? ($user->employee_id ?: '00000000-0000-0000-0000-000000000000') : null,
            'can_view_confidential' => $user->canViewConfidentialDocuments(),
            'viewer_employee_id' => $user->canViewConfidentialDocuments() ? null : $user->employee_id,
        ];

        $metrics = $this->statisticsService->getDashboardMetrics($filters);

        $total = (int) ($metrics['totalEmployees'] ?? 0);
        $academic = (int) ($metrics['academicCount'] ?? 0);
        $admin = (int) ($metrics['adminCount'] ?? 0);
        $contract = (int) ($metrics['contractCount'] ?? 0);
        $categories = $metrics['staffCategories'] ?? [];
        $academicOnly = (int) ($categories['academic_only'] ?? 0);
        $adminOnly = (int) ($categories['administrative_only'] ?? 0);
        $contractOnly = (int) ($categories['contractor_only'] ?? 0);
        $multiple = (int) ($categories['multiple'] ?? 0);
        $male = (int) ($metrics['maleCount'] ?? 0);
        $female = (int) ($metrics['femaleCount'] ?? 0);
        $activeDuty = (int) ($metrics['activeDutyCount'] ?? 0);
        $collegesCount = count($metrics['allColleges'] ?? []);
        $totalDocs = (int) ($metrics['totalDocuments'] ?? 0);

        $ranks = collect($metrics['ranksDistribution'] ?? [])->map(function ($r): array {
            $row = is_array($r) ? $r : (array) $r;

            return [
                'rank' => (string) ($row['rank_name_ar'] ?? ''),
                'count' => (int) ($row['total'] ?? 0),
            ];
        })->filter(fn ($r) => $r['count'] > 0)->values()->all();

        return response()->json([
            'ok' => true,
            'scope_unit' => $unitName !== '' ? $unitName : 'نطاق المستخدم بالكامل',
            'total_employees' => $total,
            'academic_count' => $academic,
            'admin_count' => $admin,
            'contract_count' => $contract,
            'male_count' => $male,
            'female_count' => $female,
            'active_duty_count' => $activeDuty,
            'colleges_count' => $collegesCount,
            'total_documents' => $totalDocs,
            'ranks_distribution' => $ranks,
            'staff_categories' => $categories,
            'summary' => "إجمالي الكادر الفريد ضمن النطاق: {$total}. التصنيف حصريًا: أكاديمي {$academicOnly}، إداري {$adminOnly}، متعاقد {$contractOnly}، و{$multiple} موظفًا يحمل تصنيفات متعددة. الأعداد المتداخلة السابقة كانت أكاديميًا {$academic}، إداريًا {$admin}، ومتعاقدًا {$contract}.",
            'kpis' => [
                ['label' => 'إجمالي الكادر', 'value' => $total, 'tone' => 'teal'],
                ['label' => 'أكاديميون حصريًا', 'value' => $academicOnly, 'tone' => 'blue'],
                ['label' => 'إداريون حصريًا', 'value' => $adminOnly, 'tone' => 'amber'],
                ['label' => 'تصنيفات متعددة', 'value' => $multiple, 'tone' => 'emerald'],
                ['label' => 'الكليات/الفروع', 'value' => $collegesCount, 'tone' => 'emerald'],
            ],
            'table' => [
                'title' => 'ملخص إحصاءات الكادر',
                'columns' => ['البند', 'العدد'],
                'rows' => [
                    ['إجمالي الكادر', $total],
                    ['أكاديميون حصريًا', $academicOnly],
                    ['إداريون حصريًا', $adminOnly],
                    ['متعاقدون حصريًا', $contractOnly],
                    ['تصنيفات متعددة', $multiple],
                    ['الذكور', $male],
                    ['الإناث', $female],
                    ['على رأس العمل', $activeDuty],
                ],
            ],
            'charts' => [
                [
                    'type' => 'doughnut',
                    'title' => 'توزيع الكادر حسب التصنيف حصريًا',
                    'labels' => ['أكاديمي حصريًا', 'إداري حصريًا', 'متعاقد حصريًا', 'تصنيفات متعددة'],
                    'values' => [$academicOnly, $adminOnly, $contractOnly, $multiple],
                ],
                [
                    'type' => 'bar',
                    'title' => 'توزيع الكادر حسب الجنس',
                    'labels' => ['الذكور', 'الإناث'],
                    'values' => [$male, $female],
                ],
            ],
        ]);
    }

    public function staffByUnitChart(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
            ->get();

        $counts = [];
        foreach ($employees as $emp) {
            $unitName = $emp->current_unit?->unit_name_ar ?? 'غير محدد';
            $counts[$unitName] = ($counts[$unitName] ?? 0) + 1;
        }
        arsort($counts);

        $top = array_slice($counts, 0, 12, true);
        $labels = array_keys($top);
        $values = array_values($top);
        $rows = [];
        foreach ($counts as $name => $cnt) {
            $rows[] = [$name, $cnt];
        }

        return response()->json([
            'ok' => true,
            'total_employees' => $employees->count(),
            'units_count' => count($counts),
            'summary' => 'توزيع الكادر على '.count($counts).' وحدة تنظيمية (إجمالي '.$employees->count().' موظفاً).',
            'chart' => [
                'type' => 'bar',
                'title' => 'توزيع الكادر حسب الوحدات التنظيمية',
                'labels' => $labels,
                'values' => $values,
            ],
            'table' => [
                'title' => 'تفصيل الكادر حسب الوحدة',
                'columns' => ['الوحدة التنظيمية', 'العدد'],
                'rows' => $rows,
            ],
        ]);
    }

    public function qualificationsAndRanksChart(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with([
                'appointmentQualLevel',
                'qualifications.level',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
            ])
            ->get();

        $qualCounts = [];
        $rankCounts = [];
        foreach ($employees as $emp) {
            $highestQual = $emp->qualifications
                ->sortByDesc(fn ($q) => (int) ($q->level?->level_order ?? 0))
                ->first();
            $qual = $highestQual?->level?->level_name_ar
                ?? $emp->appointmentQualLevel?->level_name_ar
                ?? 'غير محدد';
            $qualCounts[$qual] = ($qualCounts[$qual] ?? 0) + 1;

            if ($emp->academicStaff) {
                $rank = $emp->current_academic_rank?->rank_name_ar ?? 'غير محددة';
                $rankCounts[$rank] = ($rankCounts[$rank] ?? 0) + 1;
            }
        }
        arsort($qualCounts);
        arsort($rankCounts);

        $charts = [
            [
                'type' => 'bar',
                'title' => 'توزيع المؤهلات العلمية',
                'labels' => array_keys($qualCounts),
                'values' => array_values($qualCounts),
            ],
        ];
        $tables = [
            [
                'title' => 'توزيع المؤهلات العلمية',
                'columns' => ['المؤهل', 'العدد'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($qualCounts), array_values($qualCounts)),
            ],
        ];

        if (! empty($rankCounts)) {
            $charts[] = [
                'type' => 'doughnut',
                'title' => 'توزيع الرتب العلمية للأكاديميين',
                'labels' => array_keys($rankCounts),
                'values' => array_values($rankCounts),
            ];
            $tables[] = [
                'title' => 'توزيع الرتب العلمية',
                'columns' => ['الرتبة العلمية', 'العدد'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($rankCounts), array_values($rankCounts)),
            ];
        }

        return response()->json([
            'ok' => true,
            'total_employees' => $employees->count(),
            'summary' => 'تحليل المؤهلات العلمية والرتب الأكاديمية لإجمالي '.$employees->count().' موظفاً.',
            'charts' => $charts,
            'tables' => $tables,
        ]);
    }

    public function ageAndRetirementForecast(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $years = min(10, max(1, (int) $request->query('years', 5)));
        $retAge = min(75, max(50, (int) $request->query('retirement_age', 60)));

        $employees = Employee::query()
            ->visibleTo($user)
            ->active()
            ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit'])
            ->get();

        $brackets = ['أقل من 30' => 0, '30 - 39' => 0, '40 - 49' => 0, '50 - 59' => 0, '60 فأكثر' => 0, 'غير مسجل' => 0];
        $currentYear = (int) now()->year;
        $forecastByYear = [];
        for ($i = 0; $i < $years; $i++) {
            $forecastByYear[(string) ($currentYear + $i)] = 0;
        }
        $upcomingRows = [];

        foreach ($employees as $emp) {
            if (! $emp->date_of_birth) {
                $brackets['غير مسجل']++;

                continue;
            }
            $age = $emp->date_of_birth->age;
            if ($age < 30) {
                $brackets['أقل من 30']++;
            } elseif ($age < 40) {
                $brackets['30 - 39']++;
            } elseif ($age < 50) {
                $brackets['40 - 49']++;
            } elseif ($age < 60) {
                $brackets['50 - 59']++;
            } else {
                $brackets['60 فأكثر']++;
            }

            $retYear = $emp->date_of_birth->year + $retAge;
            if ($retYear <= $currentYear + $years - 1) {
                $bucketYear = (string) max($currentYear, $retYear);
                if (isset($forecastByYear[$bucketYear])) {
                    $forecastByYear[$bucketYear]++;
                }
                $upcomingRows[] = [
                    $emp->full_name_ar,
                    $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                    (string) $age,
                    (string) $retYear,
                ];
            }
        }

        return response()->json([
            'ok' => true,
            'total_employees' => $employees->count(),
            'upcoming_retirements_count' => count($upcomingRows),
            'retirement_age' => $retAge,
            'summary' => 'تحليل الفئات العمرية والتقاعد المتوقع (سن '.$retAge.') خلال '.$years.' سنوات: '.count($upcomingRows).' موظفاً.',
            'charts' => [
                [
                    'type' => 'column',
                    'title' => 'توزيع الفئات العمرية للموظفين',
                    'labels' => array_keys($brackets),
                    'values' => array_values($brackets),
                ],
                [
                    'type' => 'line',
                    'title' => "التقاعد المتوقع خلال {$years} سنوات (سن {$retAge})",
                    'labels' => array_keys($forecastByYear),
                    'values' => array_values($forecastByYear),
                ],
            ],
            'table' => [
                'title' => 'الموظفون القريبون من سن التقاعد',
                'columns' => ['الاسم', 'الوحدة', 'العمر الحالي', 'سنة التقاعد المتوقعة'],
                'rows' => array_slice($upcomingRows, 0, 20),
            ],
        ]);
    }

    public function searchEmployees(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! $user->hasPermission('employees.view') && ! $user->isSelfOnly()) {
            return response()->json([
                'ok' => false,
                'summary' => 'ليس لديك صلاحية البحث في سجلات الكادر.',
            ], 403);
        }

        return response()->json($this->analyticsService->advancedSearch($user, $request->query()));
    }

    public function employeeProfile(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $identifier = trim((string) $request->query('identifier', ''));
        if ($identifier === '') {
            return response()->json(['ok' => false, 'summary' => 'يرجى تحديد اسم الموظف أو رقمه الوظيفي.']);
        }

        $query = Employee::query()
            ->visibleTo($user)
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'exactSpecialization',
                'appointmentQualLevel',
                'qualifications.level',
                'qualifications.specialization',
                'qualifications.university.country',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor',
            ]);

        if (Str::isUuid($identifier)) {
            $query->where('employee_id', $identifier);
        } else {
            $query->search(ArabicSearchService::stripPersonTitle($identifier), false);
        }

        $emp = $query->first();
        if (! $emp) {
            return response()->json([
                'ok' => true,
                'found' => false,
                'summary' => "لم يتم العثور على موظف باسم أو رقم '{$identifier}' في سجلات الجامعة.",
            ]);
        }
        $isSelf = ! empty($user->employee_id) && (string) $user->employee_id === (string) $emp->employee_id;
        if (! $isSelf && ! $user->hasPermission('employees.view')) {
            return response()->json([
                'ok' => false,
                'summary' => 'ليس لديك صلاحية عرض ملفات الكادر.',
            ], 403);
        }

        $qualifications = $emp->qualifications->map(fn ($q) => [
            'level' => $q->level?->level_name_ar ?? '',
            'specialization' => $q->specialization?->specialization_name_ar ?? '',
            'country' => $q->country?->country_name_ar ?? '',
            'year' => $q->graduation_date?->format('Y'),
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'found' => true,
            'profile' => [
                'employee_id' => $emp->employee_id,
                'employee_number' => $emp->employee_number,
                'full_name_ar' => $emp->full_name_ar,
                'gender' => $emp->gender_label,
                'age' => $emp->date_of_birth?->age,
                'staff_type' => $emp->staff_type_label,
                'unit_name' => $emp->current_unit?->unit_name_ar ?? 'غير محدد',
                'specialization' => $emp->exactSpecialization?->specialization_name_ar ?? 'غير محدد',
                'appointment_qualification' => $emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد',
                'academic_rank' => $emp->current_academic_rank?->rank_name_ar,
                'job_grade' => $emp->current_job_grade?->grade_name_ar,
                'first_appointment_date' => $emp->first_appointment_date?->format('Y-m-d'),
                'qualifications' => $qualifications,
            ],
            'summary' => "ملف الموظف {$emp->full_name_ar} ({$emp->staff_type_label}) في {$emp->current_unit?->unit_name_ar}.",
        ]);
    }

    public function employeeDocuments(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);

        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $identifier = trim($validated['identifier']);
        $employeeQuery = Employee::query()->visibleTo($user);

        if (Str::isUuid($identifier)) {
            $employeeQuery->where('employee_id', $identifier);
        } else {
            $employeeQuery->search(ArabicSearchService::stripPersonTitle($identifier), false);
        }

        $employees = $employeeQuery->limit(6)->get();
        if ($employees->isEmpty()) {
            return response()->json([
                'ok' => true,
                'found' => false,
                'summary' => "لم يتم العثور على موظف باسم أو رقم '{$identifier}'.",
                'attachments' => [],
            ]);
        }

        if ($employees->count() > 1) {
            return response()->json([
                'ok' => true,
                'found' => false,
                'ambiguous' => true,
                'candidates' => $employees->map(fn (Employee $employee): array => [
                    'employee_id' => $employee->employee_id,
                    'employee_number' => $employee->employee_number,
                    'full_name_ar' => $employee->full_name_ar,
                ])->values(),
                'summary' => 'وجدت أكثر من موظف مطابق؛ حدّد الموظف المقصود قبل عرض وثائقه.',
                'attachments' => [],
            ]);
        }

        $employee = $employees->first();
        $isSelf = ! empty($user->employee_id) && (string) $user->employee_id === (string) $employee->employee_id;
        if (! $isSelf && ! $user->hasPermission('archive.view')) {
            return response()->json([
                'ok' => false,
                'attachments' => [],
                'summary' => 'ليس لديك صلاحية عرض وثائق هذا الموظف.',
            ], 403);
        }
        $documents = Document::query()
            ->visibleTo($user)
            ->respectingConfidentiality($user)
            ->where('employee_id', $employee->employee_id)
            ->with(['documentType:document_type_id,type_name_ar', 'currentVersion'])
            ->orderByDesc('created_at')
            ->limit((int) ($validated['limit'] ?? 20))
            ->get();

        $attachments = [];
        $rows = $documents->map(function (Document $document) use (&$attachments): array {
            $version = $document->currentVersion;
            $mimeType = strtolower((string) ($version?->mime_type ?? ''));
            $hasFile = $version && (int) $version->file_size_bytes > 0;
            $isPdf = $hasFile && $mimeType === 'application/pdf';

            if ($isPdf) {
                $attachments[] = [
                    'name' => (string) ($version->original_file_name ?: $document->document_title ?: 'document.pdf'),
                    'download_url' => route('ai_assistant.files.download', $version->document_version_id, false),
                    'mime_type' => 'application/pdf',
                    'size_bytes' => (int) $version->file_size_bytes,
                    'kind' => 'archive_document',
                ];
            }

            return [
                'document' => (string) ($document->document_title ?: 'وثيقة'),
                'type' => (string) ($document->documentType?->type_name_ar ?? 'عام'),
                'date' => $document->document_date?->format('Y-m-d') ?? $document->created_at?->format('Y-m-d'),
                'file' => $hasFile ? (string) ($version->original_file_name ?: 'مرفق') : 'لا يوجد ملف رقمي',
                'format' => $mimeType ?: '—',
                'pdf_download_available' => $isPdf ? 'نعم' : 'لا',
            ];
        })->values()->all();

        return response()->json([
            'ok' => true,
            'found' => true,
            'employee' => [
                'employee_id' => $employee->employee_id,
                'employee_number' => $employee->employee_number,
                'full_name_ar' => $employee->full_name_ar,
            ],
            'documents_count' => count($rows),
            'pdf_count' => count($attachments),
            'attachments' => $attachments,
            'table' => [
                'title' => 'وثائق الموظف '.$employee->full_name_ar,
                'columns' => ['الوثيقة', 'النوع', 'التاريخ', 'الملف', 'الصيغة', 'تنزيل PDF'],
                'rows' => $rows,
            ],
            'summary' => 'تم العثور على '.count($rows).' وثيقة، منها '.count($attachments).' ملف PDF قابل للتنزيل.',
        ]);
    }

    public function units(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $search = trim((string) $request->query('search', ''));
        $unitType = trim((string) $request->query('unit_type', ''));
        $accessibleIds = $user->accessibleUnitIds();

        $baseQuery = OrganizationalUnit::query()
            ->where('is_active', true)
            ->when($accessibleIds !== null, function ($q) use ($accessibleIds): void {
                if (empty($accessibleIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn('organizational_unit_id', $accessibleIds);
                }
            })
            ->with('unitType');
        $allUnits = (clone $baseQuery)->get();
        $byTypeCounts = [];
        foreach ($allUnits as $u) {
            $typeLabel = $u->unit_type_name ?: 'أخرى';
            $byTypeCounts[$typeLabel] = ($byTypeCounts[$typeLabel] ?? 0) + 1;
        }
        arsort($byTypeCounts);

        $filteredQuery = clone $baseQuery;
        if ($unitType !== '') {
            $typeId = UnitType::idForCode($unitType);
            if ($typeId !== null) {
                $filteredQuery->where('unit_type_id', $typeId);
            } else {
                $filteredQuery->whereHas('unitType', fn ($q) => $q->whereRaw('LOWER(COALESCE(scope_level, \'\')) = ?', [strtolower($unitType)]));
            }
        }
        if ($search !== '') {
            ArabicSearchService::whereNormalizedMatch($filteredQuery, 'unit_name_ar', $search);
        }

        $units = $filteredQuery->orderBy('unit_name_ar')->limit(150)->get();

        $items = $units->map(fn (OrganizationalUnit $u) => [
            'unit_id' => $u->organizational_unit_id,
            'unit_name_ar' => $u->unit_name_ar,
            'unit_type' => $u->unit_type_name ?: ($u->unit_type ?? '-'),
        ])->values()->all();

        $facultiesCount = $allUnits->filter(fn ($u) => $u->unit_type === 'faculty')->count();
        $departmentsCount = $allUnits->filter(fn ($u) => $u->unit_type === 'department')->count();
        $centersCount = $allUnits->filter(fn ($u) => $u->unit_type === 'center')->count();

        $summaryParts = [];
        foreach ($byTypeCounts as $lbl => $cnt) {
            $summaryParts[] = "{$lbl}: {$cnt}";
        }

        return response()->json([
            'ok' => true,
            'total_units' => $allUnits->count(),
            'matched_count' => count($items),
            'faculties_count' => $facultiesCount,
            'departments_count' => $departmentsCount,
            'centers_count' => $centersCount,
            'by_type' => $byTypeCounts,
            'units' => $items,
            'summary' => 'إجمالي الوحدات التنظيمية النشطة في نطاقك: '.$allUnits->count().' ('.implode('، ', $summaryParts).'). عدد النتائج المطابقة للتصفية الحالية: '.count($items).'.',
            'kpis' => [
                ['label' => 'إجمالي الوحدات', 'value' => $allUnits->count(), 'tone' => 'slate'],
                ['label' => 'الكليات', 'value' => $facultiesCount, 'tone' => 'teal'],
                ['label' => 'الأقسام العلمية/الإدارية', 'value' => $departmentsCount, 'tone' => 'blue'],
                ['label' => 'المراكز', 'value' => $centersCount, 'tone' => 'amber'],
            ],
            'chart' => [
                'type' => 'column',
                'title' => 'توزيع الوحدات التنظيمية حسب النوع',
                'labels' => array_keys($byTypeCounts),
                'values' => array_values($byTypeCounts),
            ],
            'table' => [
                'title' => 'الوحدات التنظيمية ('.count($items).')',
                'columns' => ['اسم الوحدة', 'النوع'],
                'rows' => array_map(fn ($u) => [$u['unit_name_ar'], $u['unit_type'] ?? '-'], array_slice($items, 0, 30)),
            ],
        ]);
    }

    public function alerts(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        $payload = $this->alertService->alertsForUser($user);
        $rawAlerts = is_array($payload['alerts'] ?? null) ? $payload['alerts'] : [];
        $unreadCount = (int) ($payload['unread_count'] ?? count($rawAlerts));

        $severityMap = [
            'danger' => 'حرج',
            'warning' => 'عالي',
            'info' => 'متوسط',
        ];

        $items = collect($rawAlerts)->take(20)->map(function ($a) use ($severityMap): array {
            $row = is_array($a) ? $a : (array) $a;
            $sev = (string) ($row['severity'] ?? 'info');

            return [
                'severity' => $severityMap[$sev] ?? $sev,
                'category' => (string) ($row['category'] ?? ''),
                'title' => (string) ($row['title'] ?? ''),
                'summary' => (string) ($row['summary'] ?? ''),
            ];
        })->values()->all();

        return response()->json([
            'ok' => true,
            'count' => $unreadCount,
            'returned_count' => count($items),
            'alerts' => $items,
            'summary' => "عدد التنبيهات التشغيلية النشطة ضمن نطاق صلاحيتك: {$unreadCount}.",
            'table' => [
                'title' => "التنبيهات التشغيلية النشطة ({$unreadCount})",
                'columns' => ['الأهمية', 'التنبيه', 'التفاصيل'],
                'rows' => array_map(fn ($a) => [$a['severity'], $a['title'], $a['summary']], $items),
            ],
        ]);
    }

    private function findUnitByName(string $name, AppUser $user): ?OrganizationalUnit
    {
        return AiAnalyticsService::resolveUnitForUser($user, $name);
    }
}
