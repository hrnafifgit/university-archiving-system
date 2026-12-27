<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\OrganizationalUnit;
use App\Models\Scopes\ActiveOnlyScope;
use App\Models\University;
use App\Services\ActivityNotificationService;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\CareerProgressionService;
use App\Services\DocumentOcrClient;
use App\Services\EmployeeOnboardingService;
use App\Services\EncryptionAtRestService;
use App\Services\OperationalAlertService;
use App\Services\ReferenceCacheService;
use App\Services\StaffOcrMappingService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeOnboardingService $onboarding
    ) {}

    /**
     * دليل وسجلات الكادر مع دعم الفلاتر الشاملة والبحث السريع وصلاحيات النطاق
     */
    public function index(Request $request)
    {
        $user = $this->currentUser();
        $isPjaxPartial = $request->header('X-Pjax-Partial') === '1';
        if ($user && ! $user->canAccessEmployeesDirectory()) {
            if (! $request->expectsJson() && (! $request->ajax() || $isPjaxPartial)) {
                return $user->canViewOwnProfile()
                    ? redirect()->route('profile.self')
                    : redirect()->route('account.show');
            }

            abort(403, 'ليس لديك صلاحية للوصول إلى دليل الكادر.');
        }

        $isInactiveView = $request->input('is_active') === '0';
        if ($isInactiveView && ! $user?->isSuperAdmin()) {
            abort(403, 'عرض ملفات الكادر المعطلة محصور بمدير النظام.');
        }

        $isArchivedView = $request->boolean('archived');
        $query = ($isInactiveView
            ? Employee::withoutGlobalScope(ActiveOnlyScope::class)
                ->where('employees.is_active', false)
            : Employee::visibleTo($user))
            ->approvedOnly()
            ->withCount([
                'documents' => fn ($dq) => $dq->visibleTo($user)->respectingConfidentiality($user),
            ])
            ->with([
                'currentUnitAssignment.organizationalUnit.parent.parent.parent',
                'latestUnitAssignment.organizationalUnit.parent.parent.parent',
                'academicStaff.currentRankAssignment.academicRank',
                'academicStaff.latestRankAssignment.academicRank',
                'administrativeStaff.currentGradeAssignment.jobGrade',
                'administrativeStaff.latestGradeAssignment.jobGrade',
                'hourlyContractor',
                'currentEmployment.employmentStatus',
                'currentEmployment.jobTitle',
                'latestEmployment.employmentStatus',
                'latestEmployment.jobTitle',
                'qualifications.level',
                'photoDocument' => fn ($q) => $q->respectingConfidentiality($user)->with('currentVersion'),
                'appointingAuthority',
            ]);

        $this->applyDirectoryFilters($query, $request);

        $paged = BrowseLimitService::paginate(
            $query->orderByRaw("EXISTS (SELECT 1 FROM employment_records er JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id AND es.is_active = TRUE WHERE er.employee_id = employees.employee_id AND er.is_primary = true AND er.end_date IS NULL AND es.status_name_ar IN ('موجود', 'على رأس العمل')) DESC")
                ->orderBy('full_name_ar'),
            $request,
            BrowseLimitService::DEFAULT_PER_PAGE
        );
        $employees = $paged['paginator'];
        $totalMatched = $paged['actualTotal'];
        $employeesHasMore = $paged['hasMore'];
        $employeesCapReached = $paged['capReached'];

        if (! $isPjaxPartial && ($request->ajax() || $request->boolean('ajax'))) {
            $startIndex = $paged['startIndex'];
            $isEmptyAppendPage = $employees->isEmpty() && $employees->currentPage() > 1;

            return response()->json(array_merge([
                'html' => $isEmptyAppendPage ? '' : view('employees._rows', compact('employees', 'startIndex'))->render(),
                'mobile_html' => $isEmptyAppendPage ? '' : view('employees._mobile_cards', compact('employees', 'startIndex'))->render(),
                'total_matched' => $totalMatched,
            ], BrowseLimitService::jsonPaginationMeta($paged)));
        }

        $unitIds = $user ? $user->accessibleUnitIds() : null;
        $colleges = OrganizationalUnit::accessibleTopBranches($unitIds);

        $ranks = ReferenceCacheService::academicRanks();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();
        $governorates = ReferenceCacheService::governorates();
        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($unitIds, onlyActive: true);

        return view('employees.index', compact(
            'employees',
            'colleges',
            'unitHierarchyOptions',
            'ranks',
            'appointingAuthorities',
            'governorates',
            'isArchivedView',
            'totalMatched',
            'employeesHasMore',
            'employeesCapReached'
        ));
    }

    /**
     * البحث الفوري (AJAX) عن الكادر ضمن النطاق التنظيمي المصرح به،
     * مع دعم التصفح المتدرج (Scroll Pagination) عند تمرير paginate=1.
     */
    public function search(Request $request)
    {
        $user = $this->currentUser();
        $q = trim((string) ($request->input('q') ?? $request->input('search', '')));
        $isPaginated = $request->boolean('paginate');

        if (! $isPaginated && $q === '') {
            return response()->json([]);
        }

        $canViewEmployees = $user && $user->hasPermission('employees.view');

        $query = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor.latestContract',
            ]);

        $excludeId = trim((string) $request->input('exclude_id', ''));
        if ($excludeId !== '' && Str::isUuid($excludeId)) {
            $query->where('employees.employee_id', '!=', $excludeId);
        }

        if ($q !== '') {
            $query->search($q, $canViewEmployees);
        }

        $mapEmployee = static function (Employee $emp) use ($canViewEmployees): array {
            $unitName = $emp->current_unit?->unit_name_ar ?? 'غير محدد';

            return [
                'id' => $emp->employee_id,
                'employee_id' => $emp->employee_id,
                'full_name_ar' => $emp->full_name_ar,
                'normalized_name' => ArabicSearchService::normalize($emp->full_name_ar),
                'employee_number' => $emp->employee_number,
                'national_id_masked' => $canViewEmployees ? EncryptionAtRestService::maskIdentifier($emp->national_id) : null,
                'unit_name' => $unitName,
                'staff_type' => $emp->staff_type_label,
                'text' => $emp->full_name_ar.($emp->employee_number ? ' ('.$emp->employee_number.')' : ''),
            ];
        };

        if ($isPaginated) {
            $query->orderByRaw("EXISTS (SELECT 1 FROM employment_records er JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id AND es.is_active = TRUE WHERE er.employee_id = employees.employee_id AND er.is_primary = true AND er.end_date IS NULL AND es.status_name_ar IN ('موجود', 'على رأس العمل')) DESC")
                ->orderBy('full_name_ar');

            $paged = BrowseLimitService::paginate($query, $request, BrowseLimitService::DEFAULT_PER_PAGE);
            $items = $paged['paginator']->getCollection()->map($mapEmployee)->values();

            return response()->json(array_merge([
                'items' => $items,
            ], BrowseLimitService::jsonPaginationMeta($paged)));
        }

        $items = $query->limit(15)->get()->map($mapEmployee)->values();

        return response()->json($items);
    }

    /**
     * التحقق السريع من وجود الاسم أو الرقم الوظيفي مسبقاً في قاعدة البيانات دون كشف بيانات السجلات الأخرى.
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $excludeId = trim((string) $request->input('exclude_id', ''));
        $rawName = trim((string) $request->input('full_name_ar', ''));
        $rawEmpNumber = trim((string) $request->input('employee_number', ''));

        $nameExists = false;
        if ($rawName !== '') {
            $normalizedSpaces = preg_replace('/\s+/u', ' ', $rawName) ?? $rawName;
            $normalized = ArabicSearchService::normalize($normalizedSpaces);

            if ($normalized !== '') {
                $nameExists = Employee::withoutGlobalScope(ActiveOnlyScope::class)
                    ->when($excludeId !== '' && Str::isUuid($excludeId), fn (Builder $q) => $q->where('employee_id', '!=', $excludeId))
                    ->when(
                        DB::getDriverName() === 'pgsql',
                        fn (Builder $q) => $q->whereRaw('uas_normalize_ar(full_name_ar) = ?', [$normalized]),
                        fn (Builder $q) => $q->whereRaw('LOWER(TRIM(full_name_ar)) = ?', [mb_strtolower($normalizedSpaces)])
                    )
                    ->exists();
            }
        }

        $employeeNumberExists = false;
        if ($rawEmpNumber !== '') {
            $employeeNumberExists = Employee::withoutGlobalScope(ActiveOnlyScope::class)
                ->when($excludeId !== '' && Str::isUuid($excludeId), fn (Builder $q) => $q->where('employee_id', '!=', $excludeId))
                ->whereRaw('LOWER(TRIM(employee_number)) = ?', [mb_strtolower($rawEmpNumber)])
                ->exists();
        }

        return response()->json([
            'name_exists' => $nameExists,
            'employee_number_exists' => $employeeNumberExists,
        ]);
    }

    /**
     * شاشة فتح ملف كادر جديد بالبيانات الرئيسية المشتركة وصفات الكيانات الخاصة بكل تصنيف والبيانات المرتبطة
     */
    public function create()
    {
        $user = $this->currentUser();
        $allowedIds = $user?->accessibleUnitIds();
        $colleges = OrganizationalUnit::accessibleTopBranches($allowedIds, withActiveChildren: true);

        $specializations = ReferenceCacheService::specializations();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $qualificationGrades = ReferenceCacheService::qualificationGrades();
        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $employmentStatuses = ReferenceCacheService::employmentStatuses();
        $jobPositions = ReferenceCacheService::jobPositions();
        $jobTitles = ReferenceCacheService::jobTitles();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $documentTypes = ReferenceCacheService::documentTypes();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();
        $governorates = ReferenceCacheService::governorates();

        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);

        return view('employees.create', compact(
            'colleges',
            'unitHierarchyOptions',
            'specializations',
            'qualLevels',
            'qualificationGrades',
            'ranks',
            'grades',
            'employmentStatuses',
            'jobPositions',
            'jobTitles',
            'universities',
            'countries',
            'documentTypes',
            'appointingAuthorities',
            'governorates'
        ));
    }

    /**
     * تحليل وثيقة مرفوعة عبر خدمة الذكاء الاصطناعي (OCR API) واستخراج حقول إضافة الكادر.
     */
    public function extractFromDocument(
        Request $request,
        DocumentOcrClient $ocrClient,
        StaffOcrMappingService $mapper
    ): JsonResponse {
        if (! app()->runningUnitTests()) {
            @set_time_limit(300);
        }

        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['ok' => false, 'error' => 'انتهت الجلسة.'], 401);
        }
        $this->authorizePolicy($user, 'create', Employee::class);

        $validated = $request->validate([
            'scope' => ['nullable', 'string', 'in:all,personal,qualification,employment'],
            'document' => ['required', 'file', 'max:20480'],
        ]);

        $scope = (string) ($validated['scope'] ?? 'all');
        $file = $request->file('document');
        $ocrFile = $this->extractOcrDocumentBytes($file);
        if (! $ocrFile['ok']) {
            return $ocrFile['response'];
        }

        $result = $ocrClient->extractStaffDocument($user, base64_encode($ocrFile['bytes']), $scope);
        if (! ($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 502);

            return response()->json([
                'ok' => false,
                'ai_unavailable' => ($result['available'] ?? null) === false || in_array($status, [502, 503, 504], true),
                'error' => $result['error'] ?? 'تعذر تحليل الوثيقة عبر خدمة الذكاء الاصطناعي.',
            ], $status);
        }

        $rawFields = is_array($result['fields'] ?? null) ? $result['fields'] : [];
        $mapped = $mapper->map($user, $rawFields);

        AuditLogService::log('EMPLOYEE_OCR_EXTRACT', 'employees', null, null, [
            'scope' => $scope,
            'file_name' => mb_substr((string) $file->getClientOriginalName(), 0, 180),
            'source_type' => $result['source_type'] ?? '',
            'cache_hit' => (bool) ($result['cache_hit'] ?? false),
            'matched_count' => count($mapped['fields']),
        ]);

        return response()->json([
            'ok' => true,
            'scope' => $scope,
            'detected_mime' => $ocrFile['mime'],
            'fields' => $mapped['fields'],
            'matched_labels' => $mapped['matched_labels'],
            'raw_extracted' => $rawFields,
            'ocr_text' => (string) ($result['ocr_text'] ?? ''),
            'source_type' => (string) ($result['source_type'] ?? ''),
            'cache_hit' => (bool) ($result['cache_hit'] ?? false),
        ]);
    }

    /**
     * حفظ ملف كادر جديد مع تطبيق قواعد الـ ISA الكلية وسجلاته التكميلية عند توفرها
     */
    public function store(StoreEmployeeRequest $request)
    {
        $user = $this->currentUser();
        $validated = $request->validated();

        if ($user && ! empty($validated['organizational_unit_id']) && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withInput()->withErrors([
                'organizational_unit_id' => 'لا تملك صلاحية إضافة كوادر لهذه الوحدة التنظيمية.',
            ]);
        }

        $canImportOrCreateType = $validated['staff_type'] === 'dual'
            ? ($user && $user->canAccessStaffType('academic') && $user->canAccessStaffType('administrative'))
            : (! $user || $user->canAccessStaffType($validated['staff_type'], $validated['job_classification'] ?? null));
        if ($user && ! $canImportOrCreateType) {
            return back()->withInput()->withErrors([
                'staff_type' => 'لا تملك صلاحية إضافة كادر من هذا التصنيف ضمن نطاقك النوعي المحدد.',
            ]);
        }

        if ($user && ! $user->isSuperAdmin()) {
            if (! empty($validated['decision_number']) && ! $user->hasPermission('decisions.create')) {
                return back()->withInput()->withErrors([
                    'decision_number' => 'لا تملك صلاحية إنشاء قرارات إدارية (يتطلب صلاحية: decisions.create).',
                ]);
            }

            $hasUploadedDocs = $request->hasFile('document_file') || ! empty($request->file('documents'));
            if ($hasUploadedDocs && ! $user->hasPermission('archive.create')) {
                return back()->withInput()->withErrors([
                    'document_file' => 'لا تملك صلاحية رفع وأرشفة الوثائق (يتطلب صلاحية: archive.create).',
                ]);
            }

            if (empty($validated['university_id']) && ! empty($validated['university_name'])) {
                $existingUniv = University::where('university_name_ar', trim((string) $validated['university_name']))
                    ->when(! empty($validated['country_id']), fn ($q) => $q->where('country_id', $validated['country_id']))
                    ->exists();
                if (! $existingUniv && ! $user->hasPermission('master_data.create')) {
                    return back()->withInput()->withErrors([
                        'university_name' => 'لا تملك صلاحية إضافة جامعة جديدة في البيانات المرجعية (يتطلب صلاحية: master_data.create)؛ يرجى اختيار جامعة قائمة.',
                    ]);
                }
            }
        }

        $careerService = app(CareerProgressionService::class);
        $minLegalAge = $careerService->minLegalAgeForStaff(
            $validated['staff_type'] ?? null,
            $validated['job_classification'] ?? null
        );

        $ageError = $careerService->validateAppointmentAge(
            $validated['date_of_birth'] ?? null,
            $validated['first_appointment_date'] ?? ($validated['start_date'] ?? null),
            $minLegalAge
        );
        if ($ageError !== null) {
            return back()->withInput()->withErrors(['date_of_birth' => $ageError]);
        }

        $leadershipError = $careerService->validateLeadershipTitleAssignment(
            null,
            $validated['job_title_id'] ?? null,
            $validated['organizational_unit_id'] ?? null,
            true,
            null
        );
        if ($leadershipError !== null) {
            return back()->withInput()->withErrors(['job_title_id' => $leadershipError]);
        }

        $rankHistoryInputs = collect($validated['rank_histories'] ?? [])
            ->filter(fn ($r) => is_array($r) && ! empty($r['academic_rank_id']))
            ->values();

        $requiresAccreditation = $user && ! $user->isSuperAdmin();

        try {
            if ($requiresAccreditation) {
                $changeRequest = $this->onboarding->submitDeferredEmployeeRequest(
                    $request,
                    $validated,
                    $user,
                    $rankHistoryInputs
                );

                RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                    'change_requests',
                    (string) $user->user_id,
                    $validated['organizational_unit_id'] ?? null
                ));

                return redirect()->route('change_requests.index')
                    ->with('success', "تم رفع طلب اعتماد إنشاء ملف كادر جديد (#{$changeRequest->reference_code})؛ لن يُدرج الموظف في السجل الرسمي إلا بعد الاعتماد النهائي.");
            }

            $employee = $this->onboarding->createEmployeeProfile(
                $request,
                $validated,
                $user,
                false,
                $rankHistoryInputs
            );
        } catch (QueryException $e) {
            [$field, $message] = $this->resolveDatabaseConstraintError($e, 'store');

            return back()->withInput()->withErrors([$field => $message]);
        }

        StaffConstants::clearStatsCache();

        $actorId = $user?->user_id ? (string) $user->user_id : null;
        $unitId = $validated['organizational_unit_id'] ?? $employee->current_unit?->organizational_unit_id;
        $staffType = $validated['staff_type'] ?? null;
        $empName = $employee->full_name_ar;
        $profileUrl = route('employees.show', $employee->employee_id, false);

        ActivityNotificationService::recordAndBroadcast(
            tab: 'employees',
            actorUserId: $actorId,
            unitId: $unitId ? (string) $unitId : null,
            staffType: $staffType ? (string) $staffType : null,
            title: 'إضافة كادر جديد',
            summary: "تم فتح ملف كادر جديد ({$empName}).",
            actionCode: 'EMPLOYEE_CREATED',
            targetUrl: $profileUrl,
        );
        ActivityNotificationService::recordAndBroadcast(
            tab: 'dashboard',
            actorUserId: $actorId,
            unitId: $unitId ? (string) $unitId : null,
            staffType: $staffType ? (string) $staffType : null,
            title: 'تحديث في الرئيسية',
            summary: "تم تحديث مؤشرات الكادر إثر إضافة ({$empName}).",
            actionCode: 'EMPLOYEE_CREATED',
            targetUrl: $profileUrl,
        );

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم فتح ملف الكادر وإنشاء جميع السجلات والروابط بنجاح.');
    }

    /**
     * عرض واجهة تعديل ملف الكادر بنفس نموذج التبويبات الخمسة المعبأ مسبقاً بالبيانات الحالية.
     */
    public function edit(string $id)
    {
        $user = $this->currentUser();
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizePolicy($user, 'update', $employee, 'لا تملك صلاحية تعديل بيانات هذا الكادر.');
        $employee->load([
            'academicStaff.rankHistories.academicRank',
            'administrativeStaff.gradeHistories.jobGrade',
            'hourlyContractor.contracts',
            'hourlyContractor.latestContract',
            'unitAssignments.organizationalUnit',
            'employmentRecords.employmentStatus',
            'employmentRecords.jobTitle',
            'employmentRecords.jobPosition',
            'qualifications.level',
            'qualifications.specialization',
            'qualifications.university.country',
            'documents.documentType',
            'documents.currentVersion',
            'decisions',
        ]);

        $staffType = match (true) {
            $employee->isHourly() => 'hourly',
            $employee->isAcademic() && ($employee->hasDualNote() || $employee->isAdministrative()) => 'dual',
            $employee->isAcademic() => 'academic',
            $employee->isAdministrative() => 'administrative',
            default => 'academic',
        };
        if ($user && ! $user->isSelfOnly()) {
            $canAccessTargetType = $staffType === 'dual'
                ? ($user->canAccessStaffType('academic') && $user->canAccessStaffType('administrative'))
                : $user->canAccessStaffType($staffType, $employee->hourlyContractor?->job_classification);
            if (! $canAccessTargetType) {
                abort(403, 'لا تملك صلاحية تعديل هذا التصنيف الوظيفي ضمن نطاقك النوعي.');
            }
        }

        $allowedIds = $user?->accessibleUnitIds();
        $colleges = OrganizationalUnit::accessibleTopBranches($allowedIds, withActiveChildren: true);

        $curUnit = $employee->unitAssignments->where('is_primary_unit', true)->sortByDesc('start_date')->first()
            ?? $employee->unitAssignments->first();
        $curEmpRec = $employee->employmentRecords->where('is_primary', true)->whereNull('end_date')->first()
            ?? $employee->employmentRecords->first();
        $curAcadRanks = $employee->academicStaff?->rankHistories?->sortBy('start_date')->values() ?? collect();
        $curAdmGrades = $employee->administrativeStaff?->gradeHistories?->sortBy('start_date')->values() ?? collect();
        $curContract = $employee->hourlyContractor?->latestContract;

        $specializations = ReferenceCacheService::specializations();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $qualificationGrades = ReferenceCacheService::qualificationGrades();
        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $employmentStatuses = ReferenceCacheService::employmentStatuses();
        $jobPositions = ReferenceCacheService::jobPositions();
        $jobTitles = ReferenceCacheService::jobTitles();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $documentTypes = ReferenceCacheService::documentTypes();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();
        $governorates = ReferenceCacheService::governorates();
        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);

        $latestDecisionNumber = $employee->decisions->sortByDesc('issue_date')->first()?->decision_number;

        $editDefaults = [
            'full_name_ar' => $employee->full_name_ar,
            'gender' => StaffConstants::isFemale($employee->gender) ? 'female' : 'male',
            'employee_number' => $employee->employee_number,
            'national_id' => $employee->national_id,
            'date_of_birth' => $employee->date_of_birth?->format('Y-m-d'),
            'birth_governorate_id' => $employee->birth_governorate_id,
            'place_of_birth' => $employee->place_of_birth,
            'phone_number' => $employee->phone_number,
            'email' => $employee->email,
            'address' => $employee->address,
            'first_appointment_date' => $employee->first_appointment_date?->format('Y-m-d') ?? '',
            'appointing_authority_id' => $employee->appointing_authority_id,
            'exact_specialization_id' => $employee->exact_specialization_id,
            'appointment_qual_level_id' => $employee->appointment_qual_level_id,
            'staff_type' => $staffType === 'dual' ? 'academic' : $staffType,
            'organizational_unit_id' => $curUnit?->organizational_unit_id,
            'unit_start_date' => $curUnit?->start_date?->format('Y-m-d') ?? '',
            'employment_status_id' => $curEmpRec?->employment_status_id,
            'job_title_id' => $curEmpRec?->job_title_id,
            'job_position_id' => $curEmpRec?->job_position_id,
            'start_date' => $curEmpRec?->start_date?->format('Y-m-d') ?? '',
            'decision_number' => $latestDecisionNumber,
            'academic_appointment_date' => $employee->academicStaff?->academic_appointment_date?->format('Y-m-d') ?? '',
            'rank_histories' => $curAcadRanks->map(fn ($r) => [
                'academic_rank_id' => $r->academic_rank_id,
                'start_date' => $r->start_date?->format('Y-m-d') ?? '',
            ])->values()->all() ?: [[]],
            'admin_appointment_date' => $employee->administrativeStaff?->admin_appointment_date?->format('Y-m-d') ?? '',
            'grade_histories' => $curAdmGrades->map(fn ($g) => [
                'job_grade_id' => $g->job_grade_id,
                'start_date' => $g->start_date?->format('Y-m-d') ?? '',
            ])->values()->all() ?: [[]],
            'first_contract_date' => $employee->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? '',
            'job_classification' => $employee->hourlyContractor?->job_classification ?? 'academic',
            'contract_id' => $curContract?->contract_id,
            'contract_number' => $curContract?->contract_number,
            'weekly_hours' => $curContract?->weekly_hours,
            'contract_start_date' => $curContract?->contract_start_date?->format('Y-m-d') ?? '',
            'contract_end_date' => $curContract?->contract_end_date?->format('Y-m-d') ?? '',
            'qualifications' => $employee->qualifications->map(fn ($q) => [
                'qualification_id' => $q->qualification_id,
                'qualification_level_id' => $q->qualification_level_id,
                'qualification_grade_id' => $q->qualification_grade_id,
                'specialization_id' => $q->specialization_id,
                'university_id' => $q->university_id,
                'graduation_date' => $q->graduation_date?->format('Y-m-d') ?? '',
            ])->values()->all() ?: [[]],
        ];

        return view('employees.create', [
            'colleges' => $colleges,
            'unitHierarchyOptions' => $unitHierarchyOptions,
            'specializations' => $specializations,
            'qualLevels' => $qualLevels,
            'qualificationGrades' => $qualificationGrades,
            'ranks' => $ranks,
            'grades' => $grades,
            'employmentStatuses' => $employmentStatuses,
            'jobPositions' => $jobPositions,
            'jobTitles' => $jobTitles,
            'universities' => $universities,
            'countries' => $countries,
            'documentTypes' => $documentTypes,
            'appointingAuthorities' => $appointingAuthorities,
            'governorates' => $governorates,
            'isEdit' => true,
            'editEmployee' => $employee,
            'editDefaults' => $editDefaults,
        ]);
    }

    /**
     * حفظ تعديلات ملف الكادر عبر النموذج الشامل مع احترام الصلاحيات ومسار الاعتماد.
     */
    public function update(UpdateEmployeeRequest $request, string $id)
    {
        $user = $this->currentUser();
        $employee = $this->findVisibleEmployeeOrFail($id);
        $this->authorizePolicy($user, 'update', $employee, 'لا تملك صلاحية تعديل بيانات هذا الكادر.');
        $validated = $request->validated();

        if (! empty($validated['organizational_unit_id']) && $user && ! $user->isSelfOnly() && ! $user->canAccessUnit($validated['organizational_unit_id'])) {
            return back()->withInput()->withErrors(['organizational_unit_id' => 'لا تملك صلاحية نقل الكادر إلى وحدة خارج نطاق صلاحياتك.']);
        }

        if ($user && ! $user->isSelfOnly()) {
            $canUpdateTargetType = $validated['staff_type'] === 'dual'
                ? ($user->canAccessStaffType('academic') && $user->canAccessStaffType('administrative'))
                : $user->canAccessStaffType($validated['staff_type'], $validated['job_classification'] ?? null);
            if (! $canUpdateTargetType) {
                abort(403, 'لا تملك صلاحية تعديل هذا التصنيف الوظيفي ضمن نطاقك النوعي.');
            }
        }

        $careerService = app(CareerProgressionService::class);
        $minLegalAge = $careerService->minLegalAgeForStaff(
            $validated['staff_type'] ?? null,
            $validated['job_classification'] ?? null
        );

        $ageError = $careerService->validateAppointmentAge(
            $validated['date_of_birth'] ?? null,
            $validated['first_appointment_date'] ?? ($validated['start_date'] ?? null),
            $minLegalAge
        );
        if ($ageError !== null) {
            return back()->withInput()->withErrors(['date_of_birth' => $ageError]);
        }

        if ($validated['staff_type'] !== 'hourly') {
            $leadershipError = $careerService->validateLeadershipTitleAssignment(
                $employee,
                $validated['job_title_id'] ?? null,
                $validated['organizational_unit_id'] ?? null,
                true,
                null
            );
            if ($leadershipError !== null) {
                return back()->withInput()->withErrors(['job_title_id' => $leadershipError]);
            }
        }

        $rankHistoryInputs = collect($validated['rank_histories'] ?? [])
            ->filter(fn ($r) => is_array($r) && ! empty($r['academic_rank_id']))
            ->values();

        $requiresAccreditation = $user && ! $user->isSuperAdmin();

        if ($requiresAccreditation) {
            $queuedCount = $this->onboarding->submitDeferredEmployeeUpdateRequests(
                $request,
                $employee,
                $validated,
                $user,
                $rankHistoryInputs
            );

            if ($queuedCount === 0) {
                return redirect()->route('employees.show', $employee->employee_id)
                    ->with('info', 'لم يتم رصد أي تغييرات جديدة لإرسالها للاعتماد.');
            }

            $pendingMsg = $request->hasFile('photo_file')
                ? "تم إرسال ({$queuedCount}) طلب تعديل (بما في ذلك الصورة الشخصية الجديدة) إلى مسار الاعتماد التسلسلي، ولن تُطبق التعديلات إلا بعد موافقة مدير النظام."
                : "تم إرسال ({$queuedCount}) طلب تعديل إلى مسار الاعتماد التسلسلي، ولن تُطبق التعديلات إلا بعد موافقة مدير النظام.";

            return redirect()->route('employees.show', $employee->employee_id)
                ->with('success', $pendingMsg);
        }

        try {
            $updatedEmployee = $this->onboarding->updateEmployeeProfile(
                $request,
                $employee,
                $validated,
                $rankHistoryInputs
            );
        } catch (QueryException $e) {
            [$field, $message] = $this->resolveDatabaseConstraintError($e, 'update');

            return back()->withInput()->withErrors([$field => $message]);
        }

        StaffConstants::clearStatsCache();

        $actorId = $user?->user_id ? (string) $user->user_id : null;
        $unitId = $validated['organizational_unit_id'] ?? $updatedEmployee->current_unit?->organizational_unit_id;
        $staffType = $validated['staff_type'] ?? null;
        $empName = $updatedEmployee->full_name_ar;
        $profileUrl = route('employees.show', $updatedEmployee->employee_id, false);

        ActivityNotificationService::recordAndBroadcast(
            tab: 'employees',
            actorUserId: $actorId,
            unitId: $unitId ? (string) $unitId : null,
            staffType: $staffType ? (string) $staffType : null,
            title: 'تعديل ملف كادر',
            summary: "تم تعديل بيانات ملف الكادر ({$empName}).",
            actionCode: 'EMPLOYEE_UPDATED',
            targetUrl: $profileUrl,
        );
        ActivityNotificationService::recordAndBroadcast(
            tab: 'dashboard',
            actorUserId: $actorId,
            unitId: $unitId ? (string) $unitId : null,
            staffType: $staffType ? (string) $staffType : null,
            title: 'تحديث في الرئيسية',
            summary: "تم تحديث مؤشرات الكادر إثر تعديل ملف ({$empName}).",
            actionCode: 'EMPLOYEE_UPDATED',
            targetUrl: $profileUrl,
        );

        $successMsg = $request->hasFile('photo_file')
            ? 'تم حفظ تعديلات ملف الكادر وتحديث الصورة الشخصية بنجاح.'
            : 'تم حفظ تعديلات ملف الكادر بنجاح.';

        return redirect()->route('employees.show', $updatedEmployee->employee_id)
            ->with('success', $successMsg);
    }

    /**
     * عرض الملف الشخصي للمستخدم نفسه بالاعتماد على صلاحية profile.view المستقلة عن دليل الكادر.
     */
    public function myProfile()
    {
        $user = $this->currentUser();
        if (! $user || ! $user->employee_id) {
            return redirect()->route('account.show')
                ->with('error', 'حسابك غير مرتبط بسجل كادر لعرض الملف الشخصي.');
        }

        if (! $user->canViewOwnProfile()) {
            $message = 'عذراً، ليس لديك صلاحية لعرض الملف الشخصي.';
            if (request()->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            $referer = (string) request()->headers->get('referer', '');
            $currentUrl = request()->fullUrl();
            $hasValidReferer = $referer !== ''
                && str_starts_with($referer, request()->getSchemeAndHttpHost())
                && $referer !== $currentUrl
                && ! str_contains($referer, '/my-profile');
            $targetUrl = $hasValidReferer
                ? $referer
                : ($user->defaultLandingRoute() ?: route('account.show'));

            return redirect()->to($targetUrl)->with('error', $message);
        }

        return view('employees.show', $this->buildEmployeeShowViewData((string) $user->employee_id, true));
    }

    /**
     * عرض الملف الموحد للكادر 360° بجميع التبويبات التاريخية والمرفقات
     */
    public function show($id)
    {
        return view('employees.show', $this->buildEmployeeShowViewData((string) $id, false));
    }

    /**
     * تكوين وطباعة البطاقة الوظيفية الرسمية للكادر (بتصميم البطاقة الشخصية اليمنية وجه/ظهر مع باركود).
     */
    public function idCard(string $id)
    {
        $user = $this->currentUser();
        $isOwnProfile = $user !== null && $user->ownsEmployeeRecord($id);

        if ($isOwnProfile) {
            $employee = Employee::findOrFail($id);
            abort_unless(
                $user->canViewOwnProfile() || $user->hasPermission('employees.view'),
                403,
                'ليس لديك صلاحية عرض البطاقة الوظيفية.'
            );
        } else {
            abort_unless($user && $user->hasPermission('employees.view'), 403, 'ليس لديك صلاحية تكوين بطاقة هذا الكادر.');
            $employee = $this->findVisibleEmployeeOrFail($id);
            $this->authorizePolicy($user, 'view', $employee, 'ليس لديك صلاحية عرض ملف هذا الكادر ضمن نطاقك.');
        }

        // المستخدمون المصرح لهم بالتقارير تُفتح لهم البطاقة داخل تبويب بيان الحالة نفسه
        if ($user && $user->hasPermission('reports.view') && ! request()->boolean('standalone')) {
            return redirect()->route('reports.index', [
                'type' => 'individual',
                'employee_id' => $employee->employee_id,
                'view' => 'id_card',
            ]);
        }

        $visibleDocsScope = fn ($q) => $q->respectingConfidentiality($user);
        $employee->load([
            'photoDocument' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor.latestContract',
            'currentEmployment.employmentStatus',
            'currentEmployment.jobPosition',
            'currentEmployment.jobTitle',
            'latestEmployment.employmentStatus',
            'latestEmployment.jobPosition',
            'latestEmployment.jobTitle',
        ]);

        return view('employees.id_card', [
            'employee' => $employee,
            'isOwnProfile' => $isOwnProfile,
            'idCardData' => ReportController::buildIdCardData($employee),
        ]);
    }

    /**
     * إرجاع أجزاء ملف الموظف المحدّثة بشكل غير متزامن لتحديث الواجهة لحظياً بدون إعادة تحميل.
     */
    public function liveSections(Request $request, string $id): JsonResponse
    {
        $viewData = $this->buildEmployeeShowViewData($id, false);
        $employee = $viewData['employee'];
        $user = $this->currentUser();
        $isOwnProfile = (bool) ($viewData['isOwnProfile'] ?? false);

        $photoDocId = $employee->photoDocument?->document_id;
        $archivedDocs = $employee->documents
            ->filter(fn ($d) => $d->document_id !== $photoDocId && ! str_contains((string) $d->documentType?->type_name_ar, 'صورة شخصية'))
            ->sortByDesc('document_date');
        $curr = $employee->active_employment;
        $currUnit = $employee->current_unit;
        $acadRank = $employee->current_academic_rank;

        $canCreateEmp = $user?->hasPermission('employees.create') ?? false;
        $canUpdateEmp = $user?->hasPermission('employees.update') ?? false;
        $canDeleteEmp = ($user?->isSystemOwner() ?? false) && ($user?->hasPermission('employees.delete') ?? false);
        $canManage = $canUpdateEmp;
        $canCreateDecisions = $user?->hasPermission('decisions.create') ?? false;
        $canUpdateDecisions = $user?->hasPermission('decisions.update') ?? false;
        $canDeleteDecisions = ($user?->isSystemOwner() ?? false) && ($user?->hasPermission('decisions.delete') ?? false);
        $canManageDecisions = $canCreateDecisions || $canUpdateDecisions;
        $canDownloadDocsZip = ($isOwnProfile && ($user?->canViewOwnProfile() ?? false))
            || ($user?->hasPermission('archive.view|employees.export|reports.view') ?? false);
        $canArchiveCreate = $user?->hasPermission('archive.create') ?? false;
        $canArchiveUpdate = $user?->hasPermission('archive.update') ?? false;
        $canDeleteDocs = ($user?->isSystemOwner() ?? false) && ($user?->hasPermission('archive.delete') ?? false);
        $canViewReports = $user?->hasPermission('reports.view') ?? false;
        $canManageChangeRequests = $user?->canSubmitChangeRequestFor($employee) ?? false;
        $isSelf = $user?->isSelfOnly() ?? false;
        $hasConflict = $employee->hasDualRoleConflict();
        $empDecisions = $employee->decisions->sortByDesc('issue_date');

        $html = view('employees.partials.show._all_sections', array_merge($viewData, compact(
            'photoDocId',
            'archivedDocs',
            'curr',
            'currUnit',
            'acadRank',
            'canCreateEmp',
            'canUpdateEmp',
            'canDeleteEmp',
            'canManage',
            'canCreateDecisions',
            'canUpdateDecisions',
            'canDeleteDecisions',
            'canManageDecisions',
            'canDownloadDocsZip',
            'canArchiveCreate',
            'canArchiveUpdate',
            'canDeleteDocs',
            'canViewReports',
            'canManageChangeRequests',
            'isSelf',
            'hasConflict',
            'empDecisions'
        )))->render();

        return response()->json([
            'ok' => true,
            'employee_id' => $employee->employee_id,
            'html' => $html,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEmployeeShowViewData(string $id, bool $viaMyProfile = false): array
    {
        $user = $this->currentUser();
        $isOwnProfile = $user !== null && $user->ownsEmployeeRecord((string) $id);

        if ($viaMyProfile) {
            abort_unless($user && $isOwnProfile && $user->canViewOwnProfile(), 403, 'ليس لديك صلاحية لعرض الملف الشخصي.');
            $employee = Employee::findOrFail($id);
            $this->authorizePolicy($user, 'viewOwnProfile', $employee, 'ليس لديك صلاحية لعرض الملف الشخصي.');
        } elseif ($isOwnProfile) {
            $employee = Employee::findOrFail($id);
            $this->authorizePolicy($user, 'view', $employee, 'ليس لديك صلاحية لعرض هذا الملف.');
        } else {
            if (! $user || ! $user->hasPermission('employees.view')) {
                abort(403, 'ليس لديك صلاحية لعرض ملف هذا الموظف.');
            }
            $employee = $this->findVisibleEmployeeOrFail($id);
            $this->authorizePolicy($user, 'view', $employee, 'ليس لديك صلاحية لعرض ملف هذا الموظف ضمن نطاقك.');
        }

        $visibleDocsScope = fn ($q) => $q->respectingConfidentiality($user);

        $employee->load([
            'photoDocument' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
            'appointingAuthority',
            'exactSpecialization',
            'appointmentQualLevel',
            'unitAssignments.organizationalUnit.parent',
            'currentUnitAssignment.organizationalUnit.parent',
            'latestUnitAssignment.organizationalUnit.parent',
            'academicStaff.rankHistories.academicRank',
            'academicStaff.currentRankAssignment.academicRank',
            'academicStaff.latestRankAssignment.academicRank',
            'administrativeStaff.gradeHistories.jobGrade',
            'administrativeStaff.currentGradeAssignment.jobGrade',
            'administrativeStaff.latestGradeAssignment.jobGrade',
            'hourlyContractor.contracts.documents' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
            'hourlyContractor.latestContract',
            'employmentRecords.employmentStatus',
            'employmentRecords.jobPosition',
            'employmentRecords.jobTitle',
            'currentEmployment.employmentStatus',
            'currentEmployment.jobPosition',
            'currentEmployment.jobTitle',
            'latestEmployment.employmentStatus',
            'latestEmployment.jobPosition',
            'latestEmployment.jobTitle',
            'qualifications.level',
            'qualifications.grade',
            'qualifications.university.country',
            'qualifications.specialization',
            'documents' => fn ($q) => tap($q, $visibleDocsScope)->with(['currentVersion', 'versions', 'documentType', 'qualification.level', 'decision.type', 'contract']),
            'decisions.type',
            'decisions.documents' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
            'changeRequests.requestedBy.employee',
            'changeRequests.approvals.approver.employee',
            'evaluations',
        ]);

        $allowedIds = $user?->accessibleUnitIds();
        $colleges = OrganizationalUnit::accessibleTopBranches($allowedIds, withActiveChildren: true);

        $ranks = ReferenceCacheService::academicRanks();
        $titles = ReferenceCacheService::jobTitles();
        $grades = ReferenceCacheService::jobGrades();
        $specializations = ReferenceCacheService::specializations();
        $statuses = ReferenceCacheService::employmentStatuses();
        $positions = ReferenceCacheService::jobPositions();
        $decisionTypes = ReferenceCacheService::decisionTypes();
        $empTrackType = $employee->isAcademic() && ! $employee->isAdministrative()
            ? 'academic'
            : ($employee->isHourly() ? 'hourly' : ($employee->isAdministrative() ? 'administrative' : 'dual'));
        $empJobClass = $employee->isHourly() ? $employee->hourlyContractor?->job_classification : null;
        $qualLevels = ReferenceCacheService::qualificationLevelsForStaff($empTrackType, $empJobClass);
        $allQualLevelsById = ReferenceCacheService::qualificationLevels()->keyBy('qualification_level_id');
        $qualLevels->each(function ($ql) use ($allQualLevelsById) {
            $ql->setRelation('prerequisiteLevel', $ql->prerequisite_level_id ? $allQualLevelsById->get($ql->prerequisite_level_id) : null);
        });
        $qualificationGrades = ReferenceCacheService::qualificationGrades();
        $docTypes = ReferenceCacheService::documentTypes();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();
        $governorates = ReferenceCacheService::governorates();

        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);
        $empAlertsSummary = app(OperationalAlertService::class)->alertsForEmployee($user, $employee);

        return compact(
            'employee',
            'colleges',
            'unitHierarchyOptions',
            'ranks',
            'titles',
            'grades',
            'specializations',
            'statuses',
            'positions',
            'decisionTypes',
            'qualLevels',
            'qualificationGrades',
            'docTypes',
            'universities',
            'countries',
            'appointingAuthorities',
            'governorates',
            'empAlertsSummary',
            'isOwnProfile'
        );
    }

    /**
     * أرشفة وتعطيل ملف الكادر بشكل منطقي دون فقد التاريخ الوظيفي (حصراً لمدير النظام)
     */
    public function destroy($id)
    {
        $user = $this->authorizeSystemOwner();

        $employee = $this->findVisibleEmployeeOrFail($id);
        $old = [
            'is_active' => (bool) $employee->is_active,
            'is_active_record' => (bool) $employee->is_active_record,
        ];

        DB::transaction(function () use ($employee): void {
            if ($employee->isHourly()) {
                $yesterday = now()->subDay()->toDateString();
                ContractorContract::where('employee_id', $employee->employee_id)
                    ->whereDate('contract_end_date', '>=', now()->toDateString())
                    ->update(['contract_end_date' => $yesterday]);

                $employee->forceFill(['is_active' => false])->save();

                return;
            }

            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->whereNull('end_date')
                ->update([
                    'end_date' => now()->toDateString(),
                ]);

            $employee->forceFill(['is_active' => false])->save();
        });

        AuditLogService::log('EMPLOYEE_ARCHIVE', 'employees', $employee->employee_id, $old, [
            'is_active' => false,
            'is_active_record' => false,
        ]);
        StaffConstants::clearStatsCache(
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        );

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'employees',
            $user?->user_id ? (string) $user->user_id : null,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        ));

        if (request()->expectsJson()) {
            return response()->json([
                'ok' => true,
                'employee_id' => (string) $employee->employee_id,
                'is_active' => false,
                'message' => 'تم تعطيل ملف الكادر (نشط = 0) دون المساس بسجلاته التاريخية.',
            ]);
        }

        return redirect()->route('employees.index')
            ->with('success', 'تم تعطيل ملف الكادر (نشط = 0) دون المساس بسجلاته التاريخية.');
    }

    /**
     * إعادة تنشيط ملف كادر مؤرشف (حصراً لمدير النظام)
     */
    public function restore($id)
    {
        $user = $this->authorizeSystemOwner();

        $employee = Employee::withoutGlobalScope(ActiveOnlyScope::class)->findOrFail($id);
        $old = [
            'is_active' => (bool) $employee->is_active,
            'is_active_record' => (bool) $employee->is_active_record,
        ];

        DB::transaction(function () use ($employee) {
            $employee->forceFill(['is_active' => true])->save();
            $this->reactivateEmployeeRecords($employee);
        });

        AuditLogService::log('EMPLOYEE_RESTORE', 'employees', $employee->employee_id, $old, [
            'is_active' => true,
            'is_active_record' => true,
        ]);
        StaffConstants::clearStatsCache(
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        );

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'employees',
            $user?->user_id ? (string) $user->user_id : null,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            $employee->primaryCategory()
        ));

        if (request()->expectsJson()) {
            return response()->json([
                'ok' => true,
                'employee_id' => (string) $employee->employee_id,
                'is_active' => true,
                'message' => 'تم تفعيل ملف الكادر (نشط = 1) بنجاح.',
            ]);
        }

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم تفعيل ملف الكادر (نشط = 1) بنجاح.');
    }

    /**
     * تبديل حالة النشاط 0/1 للكادر (تعطيل / تفعيل)
     */
    public function toggleActive($id)
    {
        $this->authorizeSystemOwner();
        $employee = Employee::withoutGlobalScope(ActiveOnlyScope::class)->findOrFail($id);

        return $employee->is_active
            ? $this->destroy($id)
            : $this->restore($id);
    }

    /**
     * أرشفة أو إعادة تنشيط دفعة من الكوادر المحددين (Stage 6 - حصراً لمدير النظام).
     */
    public function bulkStatus(Request $request)
    {
        $user = $this->authorizeSystemOwner();

        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1|max:200',
            'employee_ids.*' => 'uuid',
            'action' => 'required|in:archive,restore',
        ]);

        $activeFlag = $validated['action'] === 'restore';
        $employeeQuery = Employee::query();
        if ($activeFlag) {
            $employeeQuery->withoutGlobalScope(ActiveOnlyScope::class);
        }
        $employees = $employeeQuery->whereIn('employee_id', $validated['employee_ids'])->get();
        if ($employees->isEmpty()) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'لم يتم العثور على أي كوادر مطابقة للتحديد.'], 422);
            }

            return back()->with('error', 'لم يتم العثور على أي كوادر مطابقة للتحديد.');
        }

        $empIds = $employees->pluck('employee_id')->all();
        if (! $activeFlag && $user && Employee::visibleTo($user)->whereIn('employee_id', $empIds)->count() !== count($empIds)) {
            abort(403, 'تضمن التحديد كادراً خارج نطاق وحدتك التنظيمية.');
        }

        DB::transaction(function () use ($employees, $empIds, $activeFlag): void {
            if (! $activeFlag) {
                $hourlyIds = $employees->filter(fn (Employee $emp) => $emp->isHourly())->pluck('employee_id')->all();
                $permanentIds = $employees->reject(fn (Employee $emp) => $emp->isHourly())->pluck('employee_id')->all();

                if ($permanentIds !== []) {
                    EmploymentRecord::whereIn('employee_id', $permanentIds)
                        ->whereNull('end_date')
                        ->update(['end_date' => now()->toDateString()]);
                }
                if ($hourlyIds !== []) {
                    $yesterday = now()->subDay()->toDateString();
                    ContractorContract::whereIn('employee_id', $hourlyIds)
                        ->whereDate('contract_end_date', '>=', now()->toDateString())
                        ->update(['contract_end_date' => $yesterday]);
                }

                Employee::whereIn('employee_id', $empIds)->update(['is_active' => false]);

                return;
            }

            Employee::withoutGlobalScope(ActiveOnlyScope::class)
                ->whereIn('employee_id', $empIds)
                ->update(['is_active' => true]);

            foreach ($employees as $emp) {
                $this->reactivateEmployeeRecords($emp);
            }
        });

        AuditLogService::log('EMPLOYEE_BULK_STATUS', 'employees', null, null, [
            'action' => $validated['action'],
            'count' => $employees->count(),
            'employee_ids' => $employees->pluck('employee_id')->all(),
        ]);
        $singleEmployee = $employees->count() === 1 ? $employees->first() : null;
        $targetUnitId = $singleEmployee?->current_unit?->organizational_unit_id
            ? (string) $singleEmployee->current_unit->organizational_unit_id
            : null;
        $targetCategory = $singleEmployee?->primaryCategory();

        StaffConstants::clearStatsCache($targetUnitId, $targetCategory);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'employees',
            $user?->user_id ? (string) $user->user_id : null,
            $targetUnitId,
            $targetCategory
        ));

        $label = $activeFlag ? 'إعادة تنشيط' : 'أرشفة وتعطيل';
        $message = "تم {$label} ({$employees->count()}) ملف كادر بنجاح.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'count' => $employees->count(),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * تطبيق فلاتر البحث والتصفية الموحدة على دليل الكادر
     */
    private function applyDirectoryFilters(Builder $query, Request $request): void
    {
        $term = trim((string) ($request->input('search') ?? $request->input('q', '')));
        if ($term !== '') {
            $query->search($term, true);
        }

        if ($request->filled('staff_type')) {
            $query->ofStaffTypeFilter((string) $request->input('staff_type'));
        }

        if ($request->filled('college_id')) {
            $unitIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('college_id'));
            $query->whereHas('unitAssignments', function (Builder $u) use ($unitIds) {
                $u->where('is_primary_unit', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_o WHERE eou_o.employee_id = employee_organizational_units.employee_id AND eou_o.is_primary_unit = true AND eou_o.start_date > employee_organizational_units.start_date)')
                    ->whereIn('organizational_unit_id', $unitIds);
            });
        }

        if ($request->filled('unit_id')) {
            $unitId = $request->input('unit_id');
            $query->whereHas('unitAssignments', function (Builder $u) use ($unitId) {
                $u->where('is_primary_unit', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_o WHERE eou_o.employee_id = employee_organizational_units.employee_id AND eou_o.is_primary_unit = true AND eou_o.start_date > employee_organizational_units.start_date)')
                    ->where('organizational_unit_id', $unitId);
            });
        }

        if ($request->filled('rank_id')) {
            $rankId = $request->input('rank_id');
            $query->whereHas('academicStaff.rankHistories', function (Builder $r) use ($rankId) {
                $r->where('academic_rank_id', $rankId)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM academic_rank_histories arh_o WHERE arh_o.employee_id = academic_rank_histories.employee_id AND arh_o.start_date > academic_rank_histories.start_date)');
            });
        }

        if ($request->filled('status_id')) {
            $statusId = $request->input('status_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($statusId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('employment_status_id', $statusId);
            });
        }

        if ($request->filled('position_id')) {
            $positionId = $request->input('position_id');
            $query->whereHas('employmentRecords', function (Builder $e) use ($positionId) {
                $e->where('is_primary', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentEmployment'))
                    ->where('job_position_id', $positionId);
            });
        }

        if ($request->filled('appointing_authority_id')) {
            $query->where('appointing_authority_id', (int) $request->input('appointing_authority_id'));
        }

        if ($request->filled('birth_governorate_id')) {
            $query->where('birth_governorate_id', (int) $request->input('birth_governorate_id'));
        }

        if ($request->boolean('conflict')) {
            $query->whereHas('administrativeStaff')->where(function (Builder $c) {
                $c->whereHas('academicStaff')
                    ->orWhereHas('qualifications.level', fn (Builder $l) => $l
                        ->where('level_name_ar', 'like', '%دكتوراه%'));
            });
        }

        if ($request->filled('is_active') && in_array($request->input('is_active'), ['0', '1'], true)) {
            $query->where('employees.is_active', $request->input('is_active') === '1');
        }

        if ($request->has('archived')) {
            if ($request->boolean('archived')) {
                $query->whereNot(fn (Builder $q) => $q->active());
            } else {
                $query->active();
            }
        } elseif ($request->filled('active')) {
            if ($request->input('active') === '1') {
                $query->active();
            } elseif ($request->input('active') === '0') {
                $query->whereNot(fn (Builder $q) => $q->active());
            }
        }
    }

    private function reactivateEmployeeRecords(Employee $employee): void
    {
        if ($employee->is_active_record) {
            return;
        }

        if ($employee->isHourly()) {
            $today = now()->toDateString();
            $nextYear = now()->addYear()->toDateString();
            $latestContract = ContractorContract::where('employee_id', $employee->employee_id)
                ->orderByDesc('contract_end_date')
                ->orderByDesc('contract_start_date')
                ->first();

            if ($latestContract) {
                $latestContract->update([
                    'contract_start_date' => min($latestContract->contract_start_date?->toDateString() ?? $today, $today),
                    'contract_end_date' => $nextYear,
                ]);
            } elseif ($employee->hourlyContractor) {
                $employee->hourlyContractor->syncPrimaryContract([
                    'contract_number' => ContractorContract::nextContractNumberForDate($today),
                    'contract_start_date' => $today,
                    'contract_end_date' => $nextYear,
                    'weekly_hours' => 12,
                ]);
            }

            return;
        }

        $latestPrimary = EmploymentRecord::with('employmentStatus')
            ->where('employee_id', $employee->employee_id)
            ->orderByDesc('is_primary')
            ->orderByDesc('start_date')
            ->first();

        if ($latestPrimary && $latestPrimary->employmentStatus?->is_active_status) {
            $latestPrimary->update([
                'end_date' => null,
                'is_primary' => true,
            ]);

            return;
        }

        $activeStatus = EmploymentStatus::defaultActive();

        if ($activeStatus) {
            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $activeStatus->employment_status_id,
                'start_date' => now()->toDateString(),
                'is_primary' => true,
            ]);
        }
    }

    /**
     * ترجمة أخطاء قيود قاعدة البيانات إلى رسائل عربية واضحة ومبسطة للمستخدم العادي مع توثيق التفاصيل التقنية في السجل.
     *
     * @return array{0: string, 1: string} [اسم الحقل, رسالة الخطأ]
     */
    private function resolveDatabaseConstraintError(QueryException $e, string $action): array
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $rawMessage = $e->getMessage();

        if ($sqlState === 'P0001' && preg_match('/ERROR:\s*(.+?)(?:\s*CONTEXT:|$)/us', $rawMessage, $m)) {
            $clean = trim($m[1]);
            // إزالة المصطلحات التقنية أو المعرفات البرمجية من رسائل الـ Trigger لتكون مفهومة للمستخدم العادي
            $clean = preg_replace('/\s*\([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\)/i', '', $clean) ?? $clean;
            $clean = str_replace(
                ['في جدول employment_records', 'employment_records', 'hourly_contractors'],
                ['', 'السجل الوظيفي', 'المتعاقدين بالساعات'],
                $clean
            );
            $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);

            return ['error', $clean];
        }

        Log::warning("Employee {$action} database constraint failure", [
            'sqlstate' => $sqlState,
            'error' => $rawMessage,
        ]);

        if ($sqlState === '23505') {
            $uniqueMap = [
                'uq_employees_full_name_ar_norm' => ['full_name_ar', 'الاسم مسجل مسبقاً في النظام؛ لا يمكن إضافة أكثر من كادر بنفس الاسم.'],
                'employees_employee_number_key' => ['employee_number', 'الرقم الوظيفي الذي أدخلته مسجل مسبقاً لكادر آخر؛ يرجى إدخال رقم مختلف.'],
                'uq_employee_decisions_number' => ['decision_number', 'رقم القرار الإداري مسجل مسبقاً في النظام؛ يرجى التأكد من الرقم أو إدخال رقم قرار مختلف.'],
                'employee_organizational_units_pkey' => ['organizational_unit_id', 'هذا الكادر مضاف بالفعل لنفس الوحدة التنظيمية في نفس تاريخ المباشرة.'],
                'employee_decision_members_pkey' => ['decision_number', 'هذا الكادر مرتبط مسبقاً بهذا القرار الإداري.'],
            ];
            foreach ($uniqueMap as $constraint => $info) {
                if (str_contains($rawMessage, $constraint)) {
                    return $info;
                }
            }

            return ['error', 'توجد بيانات مكررة مسجلة مسبقاً في النظام؛ يرجى مراجعة الاسم والرقم الوظيفي ورقم القرار الإداري.'];
        }

        if ($sqlState === '23514') {
            $checkMap = [
                'chk_contractor_contract_dates' => ['contract_end_date', 'تاريخ انتهاء العقد يجب أن يكون مساوياً لتاريخ بدء العقد أو بعده.'],
                'chk_contractor_contract_end_date_required' => ['contract_end_date', 'تاريخ انتهاء العقد مطلوب للمتعاقد بالساعات.'],
                'chk_emp_rec_dates' => ['start_date', 'تاريخ انتهاء السجل الوظيفي لا يمكن أن يسبق تاريخ البدء.'],
                'chk_emp_dec_dates' => ['decision_number', 'تاريخ انتهاء سريان القرار الإداري لا يمكن أن يسبق تاريخ بدئه.'],
                'chk_hourly_contractors_job_classification' => ['job_classification', 'تصنيف المتعاقد غير صالح؛ يرجى اختيار أكاديمي أو إداري.'],
                'chk_documents_exclusive_entity' => ['document_file', 'حدث تعارض أثناء ربط الوثيقة المرفقة؛ يرجى إعادة رفعها والمحاولة مرة أخرى.'],
            ];
            foreach ($checkMap as $constraint => $info) {
                if (str_contains($rawMessage, $constraint)) {
                    return $info;
                }
            }

            return ['error', 'إحدى القيم المدخلة غير متوافقة مع شروط النظام (مثل ترتيب التواريخ أو تصنيف الكادر)؛ يرجى مراجعة البيانات.'];
        }

        if ($sqlState === '23502') {
            $columnLabels = [
                'full_name_ar' => ['full_name_ar', 'الاسم'],
                'employee_number' => ['employee_number', 'الرقم الوظيفي'],
                'gender' => ['gender', 'الجنس'],
                'contract_end_date' => ['contract_end_date', 'تاريخ انتهاء العقد'],
                'contract_start_date' => ['contract_start_date', 'تاريخ بدء العقد'],
                'start_date' => ['start_date', 'تاريخ المباشرة'],
                'organizational_unit_id' => ['organizational_unit_id', 'الوحدة التنظيمية'],
                'document_type_id' => ['document_type_id', 'نوع الوثيقة'],
                'decision_number' => ['decision_number', 'رقم القرار الإداري'],
                'qualification_level_id' => ['appointment_qual_level_id', 'المستوى العلمي'],
            ];
            if (preg_match('/column "([^"]+)"/i', $rawMessage, $m)) {
                $col = $m[1];
                if (isset($columnLabels[$col])) {
                    return [$columnLabels[$col][0], "الحقل ({$columnLabels[$col][1]}) مطلوب ولا يمكن تركه فارغاً."];
                }
            }

            return ['error', 'يوجد حقل إلزامي فارغ؛ يرجى استكمال جميع الحقول المطلوبة ثم المحاولة مرة أخرى.'];
        }

        if ($sqlState === '23503') {
            return ['error', 'أحد الخيارات المحددة (مثل الوحدة التنظيمية أو التخصص أو الجامعة أو نوع الوثيقة) لم يعد متاحاً؛ يرجى إعادة اختياره من القائمة.'];
        }

        if ($sqlState === '22001') {
            return ['error', 'أحد النصوص المدخلة أطول من الحد المسموح به؛ يرجى اختصاره والمحاولة مرة أخرى.'];
        }

        if ($sqlState === '22P02') {
            return ['error', 'إحدى القيم المدخلة مكتوبة بصيغة غير صحيحة (مثل التاريخ أو الرقم)؛ يرجى مراجعة الحقول والمحاولة مرة أخرى.'];
        }

        return ['error', 'تعذر حفظ بيانات الكادر بسبب تعارض أو نقص في إحدى البيانات المدخلة؛ يرجى مراجعة الحقول الأساسية (الاسم، الرقم الوظيفي، التواريخ، ورقم القرار إن وجد) ثم المحاولة مرة أخرى.'];
    }
}
