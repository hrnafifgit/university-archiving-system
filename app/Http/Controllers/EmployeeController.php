<?php

namespace App\Http\Controllers;

use App\Events\Realtime\ChangeRequestChanged;
use App\Events\Realtime\EmployeeDirectoryChanged;
use App\Http\Requests\StoreEmployeeRequest;
use App\Models\AcademicRank;
use App\Models\ContractorContract;
use App\Models\Employee;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\OrganizationalUnit;
use App\Models\University;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\CareerProgressionService;
use App\Services\EmployeeOnboardingService;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeOnboardingService $onboarding) {}

    /**
     * دليل وسجلات الكادر مع دعم الفلاتر الشاملة والبحث السريع وصلاحيات النطاق
     */
    public function index(Request $request)
    {
        $user = $this->currentUser();
        $isPjaxPartial = $request->header('X-Pjax-Partial') === '1';
        if ($user && ! $user->canAccessEmployeesDirectory() && ! $request->expectsJson() && (! $request->ajax() || $isPjaxPartial)) {
            return $user->employee_id
                ? redirect()->route('profile.self')
                : redirect()->route('account.show');
        }

        $isArchivedView = $request->boolean('archived');

        $query = Employee::visibleTo($user)
            ->approvedOnly()
            ->withCount('documents')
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
                'photoDocument.currentVersion',
                'appointingAuthority',
            ]);

        $this->applyDirectoryFilters($query, $request);

        $paged = BrowseLimitService::paginate(
            $query->orderByRaw('EXISTS (SELECT 1 FROM employment_records er JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id WHERE er.employee_id = employees.employee_id AND er.is_primary = true AND er.end_date IS NULL AND es.is_active_status = true) DESC')
                ->orderBy('full_name_ar'),
            $request,
            15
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
        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($unitIds, onlyActive: true);

        return view('employees.index', compact(
            'employees',
            'colleges',
            'unitHierarchyOptions',
            'ranks',
            'appointingAuthorities',
            'isArchivedView',
            'totalMatched',
            'employeesHasMore',
            'employeesCapReached'
        ));
    }

    /**
     * البحث الفوري (AJAX) عن الكادر ضمن النطاق التنظيمي المصرح به
     */
    public function search(Request $request)
    {
        $user = $this->currentUser();
        $q = trim((string) ($request->input('q') ?? $request->input('search', '')));

        if ($q === '') {
            return response()->json([]);
        }

        $canViewEmployees = $user && $user->hasPermission('employees.view');

        $items = Employee::visibleTo($user)
            ->approvedOnly()
            ->with([
                'currentUnitAssignment.organizationalUnit',
                'latestUnitAssignment.organizationalUnit',
                'academicStaff',
                'administrativeStaff',
                'hourlyContractor.latestContract',
            ])
            ->search($q, $canViewEmployees)
            ->limit(15)
            ->get()
            ->map(function (Employee $emp) use ($canViewEmployees) {
                $unitName = $emp->current_unit?->unit_name_ar ?? 'غير محدد';

                return [
                    'id' => $emp->employee_id,
                    'employee_id' => $emp->employee_id,
                    'full_name_ar' => $emp->full_name_ar,
                    'employee_number' => $emp->employee_number,
                    'national_id_masked' => $canViewEmployees ? EncryptionAtRestService::maskIdentifier($emp->national_id) : null,
                    'unit_name' => $unitName,
                    'staff_type' => $emp->staff_type_label,
                    'text' => $emp->full_name_ar.($emp->employee_number ? ' ('.$emp->employee_number.')' : ''),
                ];
            });

        return response()->json($items);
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
        $ranks = ReferenceCacheService::academicRanks();
        $grades = ReferenceCacheService::jobGrades();
        $employmentStatuses = ReferenceCacheService::employmentStatuses();
        $jobPositions = ReferenceCacheService::jobPositions();
        $jobTitles = ReferenceCacheService::jobTitles();
        $universities = ReferenceCacheService::universities();
        $countries = ReferenceCacheService::countries();
        $documentTypes = ReferenceCacheService::documentTypes();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();

        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);

        return view('employees.create', compact(
            'colleges',
            'unitHierarchyOptions',
            'specializations',
            'qualLevels',
            'ranks',
            'grades',
            'employmentStatuses',
            'jobPositions',
            'jobTitles',
            'universities',
            'countries',
            'documentTypes',
            'appointingAuthorities'
        ));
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

        if (in_array($validated['staff_type'], ['academic', 'dual'], true)) {
            $singleRankId = $validated['academic_rank_id'] ?? ($rankHistoryInputs->count() === 1 ? $rankHistoryInputs->first()['academic_rank_id'] : null);
            if ($singleRankId && $rankHistoryInputs->count() <= 1) {
                $initialRank = AcademicRank::find($singleRankId);
                if ($initialRank && ! $initialRank->is_entry_rank && AcademicRank::where('is_entry_rank', true)->exists()) {
                    return back()->withInput()->withErrors([
                        'academic_rank_id' => "لا يمكن تعيين الكادر الجديد مباشرة على رتبة ({$initialRank->rank_name_ar}) دون التدرج في الرتب العلمية السابقة.",
                    ]);
                }
            }
        }

        $requiresAccreditation = $user && ! $user->isSuperAdmin();

        try {
            if ($requiresAccreditation) {
                $changeRequest = $this->onboarding->submitDeferredEmployeeRequest(
                    $request,
                    $validated,
                    $user,
                    $rankHistoryInputs
                );

                RealtimeDispatcher::dispatch(new ChangeRequestChanged(
                    (string) $changeRequest->request_id,
                    'submitted',
                    (string) $changeRequest->status,
                    (string) $user->user_id,
                    null,
                    $validated['organizational_unit_id'] ?? null,
                    (string) $user->user_id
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
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $msg = null;
            if ($sqlState === 'P0001' && preg_match('/ERROR:\s*(.+?)(?:\s*CONTEXT:|$)/us', $e->getMessage(), $m)) {
                $msg = trim($m[1]);
            } else {
                Log::warning('Employee store database constraint failure', [
                    'sqlstate' => $sqlState,
                    'error' => $e->getMessage(),
                ]);
            }

            return back()->withInput()->withErrors(['error' => $msg ?: 'تعذر حفظ بيانات الموظف لتعارضها مع قواعد النزاهة في قاعدة البيانات.']);
        }

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged(
            'created',
            (string) $employee->employee_id,
            $validated['organizational_unit_id'] ?? null,
            $validated['staff_type'] ?? null,
            null,
            $user?->user_id ? (string) $user->user_id : null
        ));

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم فتح ملف الكادر وإنشاء جميع السجلات والروابط بنجاح.');
    }

    /**
     * عرض الملف الشخصي للمستخدم نفسه دون اشتراط صلاحية الاطلاع على دليل الكادر.
     */
    public function myProfile()
    {
        $user = $this->currentUser();
        if (! $user || ! $user->employee_id) {
            return redirect()->route('account.show')
                ->with('error', 'حسابك غير مرتبط بسجل كادر لعرض الملف الشخصي.');
        }

        return $this->show($user->employee_id);
    }

    /**
     * عرض الملف الموحد للكادر 360° بجميع التبويبات التاريخية والمرفقات
     */
    public function show($id)
    {
        return view('employees.show', $this->buildEmployeeShowViewData((string) $id));
    }

    /**
     * إرجاع أجزاء ملف الموظف المحدّثة بشكل غير متزامن لتحديث الواجهة لحظياً بدون إعادة تحميل.
     */
    public function liveSections(Request $request, string $id): JsonResponse
    {
        $viewData = $this->buildEmployeeShowViewData($id);
        $employee = $viewData['employee'];
        $user = $this->currentUser();

        $photoDocId = $employee->photoDocument?->document_id;
        $archivedDocs = $employee->documents
            ->filter(fn ($d) => $d->document_id !== $photoDocId && $d->documentType?->type_code !== 'PHOTO')
            ->sortByDesc('created_at');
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
        $canDownloadDocsZip = $user?->hasPermission('archive.view|employees.export|reports.view') ?? false;
        $canArchiveCreate = $user?->hasPermission('archive.create') ?? false;
        $canArchiveUpdate = $user?->hasPermission('archive.update') ?? false;
        $canDeleteDocs = ($user?->isSystemOwner() ?? false) && ($user?->hasPermission('archive.delete') ?? false);
        $canViewReports = $user?->hasPermission('reports.view') ?? false;
        $canManageChangeRequests = $user?->hasPermission('change_requests.create') ?? false;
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
    private function buildEmployeeShowViewData(string $id): array
    {
        $user = $this->currentUser();
        $sessionEmpId = session('logged_employee_id');
        $isOwnProfile = ($user && $user->employee_id && (string) $user->employee_id === (string) $id)
            || ($sessionEmpId && (string) $sessionEmpId === (string) $id);
        if (! $isOwnProfile && (! $user || ! $user->hasPermission('employees.view'))) {
            abort(403, 'ليس لديك صلاحية لعرض ملف هذا الموظف.');
        }

        $employee = $isOwnProfile
            ? Employee::findOrFail($id)
            : $this->findVisibleEmployeeOrFail($id);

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
            'qualifications.university.country',
            'qualifications.specialization',
            'qualifications.dispatchDecision.type',
            'documents' => fn ($q) => tap($q, $visibleDocsScope)->with(['currentVersion', 'versions', 'documentType', 'qualification.level', 'decision.type', 'contract']),
            'decisions.type',
            'decisions.documents' => fn ($q) => tap($q, $visibleDocsScope)->with('currentVersion'),
            'changeRequests.requestedBy.employee',
            'changeRequests.approvals.approver.employee',
        ]);

        $allowedIds = $user?->accessibleUnitIds();
        $colleges = OrganizationalUnit::accessibleTopBranches($allowedIds, withActiveChildren: true);

        $ranks = ReferenceCacheService::academicRanks();
        $titles = ReferenceCacheService::jobTitles();
        $grades = ReferenceCacheService::jobGrades();
        $specializations = ReferenceCacheService::specializations();
        $statuses = ReferenceCacheService::employmentStatuses();
        $positions = ReferenceCacheService::jobPositions();
        $decisionTypes = ReferenceCacheService::decisionTypes()->where('is_active', true)->values();
        $qualLevels = ReferenceCacheService::qualificationLevels();
        $docTypes = ReferenceCacheService::documentTypes();
        $universities = ReferenceCacheService::universities()->where('is_active', true)->values();
        $countries = ReferenceCacheService::countries();
        $appointingAuthorities = ReferenceCacheService::appointingAuthorities();

        $unitHierarchyOptions = OrganizationalUnit::buildHierarchyOptions($allowedIds, onlyActive: true);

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
            'docTypes',
            'universities',
            'countries',
            'appointingAuthorities'
        );
    }

    /**
     * أرشفة وتعطيل ملف الكادر بشكل منطقي دون فقد التاريخ الوظيفي (حصراً لمدير النظام)
     */
    public function destroy($id)
    {
        $user = $this->authorizeSystemOwner();

        $employee = $this->findVisibleEmployeeOrFail($id);
        $old = ['is_active_record' => (bool) $employee->is_active_record];

        DB::transaction(function () use ($employee) {
            if ($employee->isHourly()) {
                $yesterday = now()->subDay()->toDateString();
                ContractorContract::where('employee_id', $employee->employee_id)
                    ->whereDate('contract_end_date', '>=', now()->toDateString())
                    ->update(['contract_end_date' => $yesterday]);

                if ($employee->hourlyContractor && $employee->hourlyContractor->contract_end_date && $employee->hourlyContractor->contract_end_date->toDateString() >= now()->toDateString()) {
                    $employee->hourlyContractor->update(['contract_end_date' => $yesterday]);
                }

                return;
            }

            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->whereNull('end_date')
                ->update([
                    'end_date' => now()->toDateString(),
                ]);
        });

        AuditLogService::log('EMPLOYEE_ARCHIVE', 'employees', $employee->employee_id, $old, [
            'is_active_record' => false,
        ]);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged(
            'archived',
            (string) $employee->employee_id,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            null,
            null,
            $user?->user_id ? (string) $user->user_id : null
        ));

        if (request()->expectsJson()) {
            return response()->json([
                'ok' => true,
                'employee_id' => (string) $employee->employee_id,
                'message' => 'تم أرشفة ملف الكادر وتعطيله دون المساس بسجلاته التاريخية.',
            ]);
        }

        return redirect()->route('employees.index')
            ->with('success', 'تم أرشفة ملف الكادر وتعطيله دون المساس بسجلاته التاريخية.');
    }

    /**
     * إعادة تنشيط ملف كادر مؤرشف (حصراً لمدير النظام)
     */
    public function restore($id)
    {
        $user = $this->authorizeSystemOwner();

        $employee = $this->findVisibleEmployeeOrFail($id);
        $old = ['is_active_record' => (bool) $employee->is_active_record];

        DB::transaction(function () use ($employee) {
            $this->reactivateEmployeeRecords($employee);
        });

        AuditLogService::log('EMPLOYEE_RESTORE', 'employees', $employee->employee_id, $old, [
            'is_active_record' => true,
        ]);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged(
            'restored',
            (string) $employee->employee_id,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null,
            null,
            null,
            $user?->user_id ? (string) $user->user_id : null
        ));

        if (request()->expectsJson()) {
            return response()->json([
                'ok' => true,
                'employee_id' => (string) $employee->employee_id,
                'message' => 'تم إعادة تنشيط ملف الكادر بنجاح.',
            ]);
        }

        return redirect()->route('employees.show', $employee->employee_id)
            ->with('success', 'تم إعادة تنشيط ملف الكادر بنجاح.');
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

        $employees = Employee::whereIn('employee_id', $validated['employee_ids'])->get();
        if ($employees->isEmpty()) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'لم يتم العثور على أي كوادر مطابقة للتحديد.'], 422);
            }

            return back()->with('error', 'لم يتم العثور على أي كوادر مطابقة للتحديد.');
        }

        $empIds = $employees->pluck('employee_id')->all();
        if ($user && Employee::visibleTo($user)->whereIn('employee_id', $empIds)->count() !== count($empIds)) {
            abort(403, 'تضمن التحديد كادراً خارج نطاق وحدتك التنظيمية.');
        }

        $activeFlag = $validated['action'] === 'restore';

        DB::transaction(function () use ($employees, $activeFlag) {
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
            } else {
                foreach ($employees as $emp) {
                    $this->reactivateEmployeeRecords($emp);
                }
            }
        });

        AuditLogService::log('EMPLOYEE_BULK_STATUS', 'employees', null, null, [
            'action' => $validated['action'],
            'count' => $employees->count(),
            'employee_ids' => $employees->pluck('employee_id')->all(),
        ]);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new EmployeeDirectoryChanged(
            'bulk_'.$validated['action'],
            null,
            null,
            null,
            null,
            $user?->user_id ? (string) $user->user_id : null,
            $employees->count()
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
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->whereIn('organizational_unit_id', $unitIds);
            });
        }

        if ($request->filled('unit_id')) {
            $unitId = $request->input('unit_id');
            $query->whereHas('unitAssignments', function (Builder $u) use ($unitId) {
                $u->where('is_primary_unit', true)
                    ->where(fn ($c) => $c->whereNull('end_date')->orWhereDoesntHave('employee.currentUnitAssignment'))
                    ->where('organizational_unit_id', $unitId);
            });
        }

        if ($request->filled('rank_id')) {
            $rankId = $request->input('rank_id');
            $query->whereHas('academicStaff.rankHistories', function (Builder $r) use ($rankId) {
                $r->whereNull('end_date')->where('academic_rank_id', $rankId);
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

        if ($request->boolean('conflict')) {
            $query->whereHas('administrativeStaff')->where(function (Builder $c) {
                $c->whereHas('academicStaff')
                    ->orWhereHas('qualifications.level', fn (Builder $l) => $l
                        ->whereIn('level_code', ['DOCTORATE', 'PROF_DOCTORATE', 'BOARD', 'PHD'])
                        ->orWhere('level_name_ar', 'like', '%دكتوراه%'));
            });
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
                    'weekly_hours' => $employee->hourlyContractor->weekly_hours ?? 12,
                    'notes' => 'إعادة تنشيط ملف المتعاقد',
                ]);
            }

            if ($employee->hourlyContractor) {
                $employee->hourlyContractor->update(['contract_end_date' => $nextYear]);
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

        $activeStatus = EmploymentStatus::where('is_active_status', true)->first()
            ?? EmploymentStatus::first();

        if ($activeStatus) {
            EmploymentRecord::where('employee_id', $employee->employee_id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $activeStatus->employment_status_id,
                'start_date' => now()->toDateString(),
                'is_primary' => true,
                'notes' => 'إعادة تنشيط ملف الكادر',
            ]);
        }
    }
}
