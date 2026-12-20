<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\EmployeeUnitAssignment;
use App\Models\OrganizationalUnit;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\ArchiveComplianceService;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $isListMode = true;

        $baseVisibleQuery = Document::visibleTo($user)->respectingConfidentiality($user);

        $filteredBaseQuery = $this->buildFilteredArchiveQuery($request, $user, $isGlobalPrivileged);

        $documentsActualTotal = 0;
        $documentsCapReached = false;
        $documentsHasMore = false;
        if ($isListMode) {
            $pagedDocs = BrowseLimitService::paginate(
                (clone $filteredBaseQuery)
                    ->with([
                        'employee:employee_id,full_name_ar,employee_number',
                        'documentType:document_type_id,type_name_ar',
                        'currentVersion',
                        'qualification.level',
                        'decision.type',
                    ])
                    ->withCount('versions')
                    ->orderByDesc('documents.document_date'),
                $request,
                25
            );
            $documents = $pagedDocs['paginator'];
            $documentsActualTotal = $pagedDocs['actualTotal'];
            $documentsCapReached = $pagedDocs['capReached'];
            $documentsHasMore = $pagedDocs['hasMore'];

            $isPjaxPartial = $request->header('X-Pjax-Partial') === '1';
            if (! $isPjaxPartial && ($request->ajax() || $request->boolean('ajax')) && $request->query('section') !== 'tree') {
                $isEmptyAppendPage = $documents->isEmpty() && $documents->currentPage() > 1;
                $canCreateArchive = AppUser::canCurrent('archive.create');
                $canUpdateArchive = AppUser::canCurrent('archive.update');
                $canManageArchive = $canCreateArchive || $canUpdateArchive;
                $canDeleteArchive = ($user?->isSystemOwner() ?? false) && AppUser::canCurrent('archive.delete');

                return response()->json(array_merge([
                    'html' => $isEmptyAppendPage ? '' : view('archive.partials._rows', compact('documents', 'canManageArchive', 'canDeleteArchive'))->render(),
                    'mobile_html' => $isEmptyAppendPage ? '' : view('archive.partials._mobile_cards', compact('documents', 'canCreateArchive', 'canUpdateArchive', 'canDeleteArchive'))->render(),
                ], BrowseLimitService::jsonPaginationMeta($pagedDocs)));
            }
        } else {
            $documents = new LengthAwarePaginator([], 0, 25);
        }

        $documentTypes = ReferenceCacheService::documentTypes();

        $accessibleUnitIds = $user?->accessibleUnitIds();
        $allArchiveUnits = OrganizationalUnit::query()
            ->when($accessibleUnitIds !== null, function ($q) use ($accessibleUnitIds) {
                if (empty($accessibleUnitIds)) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->whereIn('organizational_unit_id', $accessibleUnitIds);
                }
            })
            ->with('unitType')
            ->orderBy('unit_name_ar')
            ->get(['organizational_unit_id', 'parent_unit_id', 'unit_name_ar', 'unit_type_id']);

        $archiveUnitsByParent = $allArchiveUnits->groupBy('parent_unit_id');
        $visibleUnitIdSet = $allArchiveUnits->pluck('organizational_unit_id')->flip();
        $faculties = $allArchiveUnits
            ->filter(fn ($u) => $u->unit_type !== 'university' && (! $u->parent_unit_id || ! $visibleUnitIdSet->has($u->parent_unit_id) || ($u->is_top_branch && $allArchiveUnits->firstWhere('organizational_unit_id', $u->parent_unit_id)?->unit_type === 'university')))
            ->values();

        $docCountsByType = (clone $baseVisibleQuery)
            ->select('document_type_id', DB::raw('COUNT(*) as total'))
            ->groupBy('document_type_id')
            ->pluck('total', 'document_type_id');

        $docCountsByUnit = (clone $baseVisibleQuery)
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('documents.employee_id', '=', 'eou.employee_id')
                    ->where('eou.is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
            })
            ->select('eou.organizational_unit_id', DB::raw('COUNT(DISTINCT documents.document_id) as total'))
            ->groupBy('eou.organizational_unit_id')
            ->pluck('total', 'eou.organizational_unit_id');

        $visibleApprovedEmployeeIds = Employee::visibleTo($user)
            ->approvedOnly()
            ->select('employees.employee_id');
        $staffCountsByUnit = DB::table('employee_organizational_units as eou')
            ->joinSub(clone $visibleApprovedEmployeeIds, 'visible_employees', 'eou.employee_id', '=', 'visible_employees.employee_id')
            ->where('eou.is_primary_unit', true)
            ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'))
            ->select('eou.organizational_unit_id', DB::raw('COUNT(DISTINCT eou.employee_id) as total'))
            ->groupBy('eou.organizational_unit_id')
            ->pluck('total', 'organizational_unit_id');

        [$unitCompletion, $overallCompletion] = $this->buildUnitCompletion($user, $allArchiveUnits, $archiveUnitsByParent);

        $totalDocsCount = (int) $docCountsByType->sum();
        $totalVersionsCount = (int) DocumentVersion::whereIn(
            'document_id',
            (clone $baseVisibleQuery)->select('documents.document_id')
        )->count();

        $filteredDocsCount = $isListMode ? $documentsActualTotal : $totalDocsCount;
        $versionStats = DocumentVersion::whereIn(
            'document_id',
            (clone $filteredBaseQuery)->select('documents.document_id')
        )
            ->selectRaw('COUNT(*) as versions_count')
            ->selectRaw("COUNT(DISTINCT CASE WHEN storage_key IS NOT NULL AND storage_key <> '' THEN document_id END) as digital_count")
            ->first();

        $filteredVersionsCount = (int) ($versionStats->versions_count ?? 0);
        $filteredDigitalCount = (int) ($versionStats->digital_count ?? 0);
        $filteredPaperCount = max(0, $filteredDocsCount - $filteredDigitalCount);
        $filteredTotalBytes = $this->estimateTotalStorageBytes(clone $filteredBaseQuery);

        $topTypesBreakdown = (clone $filteredBaseQuery)
            ->leftJoin('document_types as dt', 'documents.document_type_id', '=', 'dt.document_type_id')
            ->select(
                DB::raw("COALESCE(dt.type_name_ar, 'غير مصنف') as label"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('dt.type_name_ar')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $topUnitsBreakdown = (clone $filteredBaseQuery)
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('documents.employee_id', '=', 'eou.employee_id')
                    ->where('eou.is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
            })
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->select(
                'ou.unit_name_ar as label',
                DB::raw('COUNT(DISTINCT documents.document_id) as total')
            )
            ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $viewData = compact(
            'isListMode',
            'documents',
            'documentsActualTotal',
            'documentsCapReached',
            'documentsHasMore',
            'documentTypes',
            'faculties',
            'archiveUnitsByParent',
            'docCountsByType',
            'docCountsByUnit',
            'staffCountsByUnit',
            'totalDocsCount',
            'totalVersionsCount',
            'filteredDocsCount',
            'filteredVersionsCount',
            'filteredDigitalCount',
            'filteredPaperCount',
            'filteredTotalBytes',
            'topTypesBreakdown',
            'topUnitsBreakdown',
            'isGlobalPrivileged',
            'unitCompletion',
            'overallCompletion'
        );

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->boolean('ajax')) && $request->query('section') === 'tree') {
            return response()->json([
                'ok' => true,
                'html' => view('archive.partials._tree_content', $viewData)->render(),
            ]);
        }

        return view('archive.index', $viewData);
    }

    public function summary(Request $request)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();
        $filteredQuery = $this->buildFilteredArchiveQuery($request, $user, $isGlobalPrivileged);

        $documentsCount = (clone $filteredQuery)->count('documents.document_id');
        $versionStats = DocumentVersion::whereIn(
            'document_id',
            (clone $filteredQuery)->select('documents.document_id')
        )
            ->selectRaw("COUNT(DISTINCT CASE WHEN storage_key IS NOT NULL AND storage_key <> '' THEN document_id END) as digital_count")
            ->first();

        $digitalCount = (int) ($versionStats->digital_count ?? 0);
        $totalBytes = $this->estimateTotalStorageBytes(clone $filteredQuery);
        $topTypes = (clone $filteredQuery)
            ->leftJoin('document_types as dt', 'documents.document_type_id', '=', 'dt.document_type_id')
            ->select(
                DB::raw("COALESCE(dt.type_name_ar, 'غير مصنف') as label"),
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('dt.type_name_ar')
            ->orderByDesc('total')
            ->limit(5)
            ->get();
        $topUnits = (clone $filteredQuery)
            ->join('employee_organizational_units as eou', function ($j) {
                $j->on('documents.employee_id', '=', 'eou.employee_id')
                    ->where('eou.is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('eou', 'eou.employee_id'));
            })
            ->join('organizational_units as ou', 'eou.organizational_unit_id', '=', 'ou.organizational_unit_id')
            ->select(
                'ou.unit_name_ar as label',
                DB::raw('COUNT(DISTINCT documents.document_id) as total')
            )
            ->groupBy('ou.organizational_unit_id', 'ou.unit_name_ar')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $sizeLabel = $totalBytes >= 1073741824
            ? number_format($totalBytes / 1073741824, 2).' GB'
            : ($totalBytes >= 1048576
                ? number_format($totalBytes / 1048576, 1).' MB'
                : number_format($totalBytes / 1024, 0).' KB');

        return response()->json([
            'documentsCount' => $documentsCount,
            'digitalCount' => $digitalCount,
            'paperCount' => max(0, $documentsCount - $digitalCount),
            'digitalPercentage' => $documentsCount > 0 ? (int) round(($digitalCount / $documentsCount) * 100) : 0,
            'sizeLabel' => $sizeLabel,
            'types' => $topTypes->map(fn ($item) => ['label' => $item->label, 'total' => (int) $item->total])->values(),
            'units' => $topUnits->map(fn ($item) => ['label' => $item->label, 'total' => (int) $item->total])->values(),
        ]);
    }

    public function unitEmployees(Request $request, string $unitId)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $unitIds = OrganizationalUnit::selfAndDescendantIds($unitId);

        $q = trim((string) $request->input('q', ''));
        $empQuery = Employee::visibleTo($user)
            ->approvedOnly()
            ->whereHas('unitAssignments', function ($uq) use ($unitIds) {
                $uq->whereIn('organizational_unit_id', $unitIds)
                    ->where('is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('employee_organizational_units', 'employee_organizational_units.employee_id'));
            })
            ->when($q !== '', fn ($query) => $query->search($q, false))
            ->withCount(['documents' => function ($dq) use ($user) {
                $dq->visibleTo($user)->respectingConfidentiality($user);
            }])
            ->orderBy('full_name_ar');

        $paged = BrowseLimitService::paginate($empQuery, $request, 25);
        $employees = $paged['paginator'];
        $compliance = app(ArchiveComplianceService::class)->evaluateEmployees(
            $employees->getCollection()->pluck('employee_id')->all(),
            $user
        );

        return response()->json([
            'current_page' => $employees->currentPage(),
            'last_page' => $employees->lastPage(),
            'total' => $paged['actualTotal'],
            'has_more' => $paged['hasMore'],
            'browse_cap' => $paged['cap'],
            'browse_cap_reached' => $paged['capReached'],
            'browse_cap_message' => $paged['capReached']
                ? BrowseLimitService::capNoticeMessage($paged['actualTotal'], $paged['cap'])
                : null,
            'data' => $employees->getCollection()->map(fn (Employee $emp) => [
                'employee_id' => $emp->employee_id,
                'full_name_ar' => $emp->full_name_ar,
                'employee_number' => $emp->employee_number,
                'documents_count' => (int) ($emp->documents_count ?? 0),
                'profile_url' => route('employees.show', $emp->employee_id, false),
                'completion_pct' => (int) ($compliance[(string) $emp->employee_id]['completion_pct'] ?? 0),
                'missing_count' => count($compliance[(string) $emp->employee_id]['missing_labels'] ?? []),
                'missing_labels' => array_values($compliance[(string) $emp->employee_id]['missing_labels'] ?? []),
            ])->values(),
        ]);
    }

    public function employeeDocuments(Request $request, string $employeeId)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $employee = Employee::visibleTo($user)->findOrFail($employeeId);

        $docsQuery = Document::visibleTo($user)
            ->respectingConfidentiality($user)
            ->where('employee_id', $employee->employee_id)
            ->with(['documentType:document_type_id,type_name_ar,applies_to', 'currentVersion'])
            ->withCount('versions')
            ->orderByDesc('document_date');

        $canDelete = ($user?->isSystemOwner() ?? false) && $user->hasPermission('archive.delete');
        $docs = $docsQuery->get()->map(function (Document $doc) use ($employee, $canDelete) {
            $v = $doc->currentVersion;
            $hasFile = $v && ! empty($v->storage_key);
            $fileSizeBytes = $hasFile ? (int) $v->file_size_bytes : 0;

            return [
                'document_id' => $doc->document_id,
                'document_type_id' => $doc->document_type_id,
                'document_title' => $doc->document_title,
                'display_title' => self::stripEmployeeNameFromTitle((string) $doc->document_title, (string) $employee->full_name_ar),
                'group' => self::documentGroup($doc),
                'type_id' => $doc->document_type_id,
                'type_name' => $doc->documentType?->type_name_ar ?? 'عام',
                'is_confidential' => (bool) $doc->is_confidential,
                'document_date' => $doc->document_date ? $doc->document_date->format('Y-m-d') : null,
                'doc_date' => $doc->document_date ? $doc->document_date->format('Y-m-d') : '—',
                'has_file' => $hasFile,
                'size_kb' => $fileSizeBytes > 0 ? (int) max(1, round($fileSizeBytes / 1024)) : 0,
                'versions_count' => (int) ($doc->versions_count ?? 0),
                'preview_url' => $v ? route('archive.preview', $v->document_version_id, false) : null,
                'download_url' => $hasFile ? route('archive.download', $v->document_version_id, false) : null,
                'update_url' => route('archive.update_metadata', $doc->document_id, false),
                'upgrade_url' => route('archive.versions.store', $doc->document_id, false),
                'delete_url' => $canDelete ? route('archive.destroy', $doc->document_id, false) : '',
                'employee' => [
                    'full_name_ar' => $employee->full_name_ar,
                ],
                'viewer' => $v ? [
                    'title' => $doc->document_title,
                    'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                    'employeeName' => $employee->full_name_ar,
                    'employeeUrl' => route('employees.show', $employee->employee_id, false),
                    'versionId' => $v->document_version_id,
                    'versionNumber' => (int) $v->version_number,
                    'mimeType' => $v->mime_type,
                    'fileName' => $v->original_file_name,
                    'fileSizeBytes' => $fileSizeBytes,
                    'sha256' => $v->checksum_sha256,
                    'previewUrl' => route('archive.preview', $v->document_version_id, false),
                    'downloadUrl' => route('archive.download', $v->document_version_id, false),
                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                ] : null,
            ];
        })->values();

        $evaluation = app(ArchiveComplianceService::class)->analyzeSingleEmployee($employee, $user);
        $pillars = [];
        foreach (ArchiveComplianceService::PILLARS as $key => $label) {
            $pillars[] = [
                'key' => $key,
                'label' => $label,
                'state' => $evaluation['pillars'][$key] ?? 'missing',
            ];
        }

        return response()->json([
            'employee' => [
                'employee_id' => $employee->employee_id,
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'profile_url' => route('employees.show', $employee->employee_id, false),
            ],
            'compliance' => [
                'completion_pct' => (int) $evaluation['completion_pct'],
                'scanned_pillars' => (int) $evaluation['scanned_pillars'],
                'total_pillars' => count(ArchiveComplianceService::PILLARS),
                'pillars' => $pillars,
            ],
            'documents' => $docs,
        ]);
    }

    /**
     * نسبة اكتمال الأرشيف لكل وحدة (مجمّعة على فروعها) والنسبة العامة ضمن نطاق المستخدم.
     *
     * @return array{0: array<string, array{pct: int, employees: int}>, 1: array{pct: int, employees: int}|null}
     */
    private function buildUnitCompletion(?AppUser $user, $allUnits, $unitsByParent): array
    {
        $totals = app(ArchiveComplianceService::class)->completionTotalsByPrimaryUnit($user);

        $memo = [];
        $rollup = function (string $unitId) use (&$rollup, &$memo, $totals, $unitsByParent): array {
            if (isset($memo[$unitId])) {
                return $memo[$unitId];
            }
            $sum = (int) ($totals[$unitId]['sum'] ?? 0);
            $count = (int) ($totals[$unitId]['count'] ?? 0);
            foreach ($unitsByParent[$unitId] ?? [] as $child) {
                [$childSum, $childCount] = $rollup((string) $child->organizational_unit_id);
                $sum += $childSum;
                $count += $childCount;
            }

            return $memo[$unitId] = [$sum, $count];
        };

        $byUnit = [];
        foreach ($allUnits as $unit) {
            [$sum, $count] = $rollup((string) $unit->organizational_unit_id);
            if ($count > 0) {
                $byUnit[(string) $unit->organizational_unit_id] = [
                    'pct' => (int) round($sum / $count),
                    'employees' => $count,
                ];
            }
        }

        $allSum = array_sum(array_column($totals, 'sum'));
        $allCount = array_sum(array_column($totals, 'count'));
        $overall = $allCount > 0 ? ['pct' => (int) round($allSum / $allCount), 'employees' => (int) $allCount] : null;

        return [$byUnit, $overall];
    }

    /**
     * يحذف اسم الكادر المكرر في نهاية عنوان الوثيقة (مثل «قرار تعيين - فلان») لأن الاسم ظاهر في رأس الملف.
     */
    private static function stripEmployeeNameFromTitle(string $title, string $employeeName): string
    {
        $employeeName = trim($employeeName);
        if ($employeeName === '') {
            return $title;
        }
        $stripped = preg_replace('/\s*[-–—:|]\s*'.preg_quote($employeeName, '/').'\s*$/u', '', $title);
        $stripped = is_string($stripped) ? trim($stripped) : $title;

        return $stripped !== '' ? $stripped : $title;
    }

    /**
     * مجموعة العرض للوثيقة داخل ملف الكادر: قرارات / مؤهلات / هوية وسيرة / أخرى.
     */
    private static function documentGroup(Document $doc): string
    {
        $type = (string) ($doc->documentType?->type_name_ar ?? '');
        $appliesTo = strtolower((string) ($doc->documentType?->applies_to ?? ''));

        if (! empty($doc->decision_id) || $appliesTo === 'decision' || str_contains($type, 'قرار')) {
            return 'decisions';
        }
        if (! empty($doc->qualification_id) || $appliesTo === 'qualification' || str_contains($type, 'شهادة') || str_contains($type, 'مؤهل')) {
            return 'qualifications';
        }
        if ($appliesTo === 'employee'
            || str_contains($type, 'بطاقة') || str_contains($type, 'هوية') || str_contains($type, 'جواز')
            || str_contains($type, 'صورة') || str_contains($type, 'سيرة')) {
            return 'identity';
        }

        return 'other';
    }

    private function buildFilteredArchiveQuery(Request $request, ?AppUser $user, bool $isGlobalPrivileged)
    {
        $query = Document::visibleTo($user);

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                ArabicSearchService::whereNormalizedMatch($q, 'document_title', $s, true, 'where');
                $q->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
            });
        }

        if ($request->filled('type_id')) {
            $query->where('documents.document_type_id', $request->input('type_id'));
        }

        if ($request->filled('unit_id') && Str::isUuid((string) $request->input('unit_id'))) {
            $unitIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('unit_id'));
            $query->whereHas('employee.unitAssignments', function ($uq) use ($unitIds) {
                $uq->whereIn('organizational_unit_id', $unitIds)
                    ->where('is_primary_unit', true)
                    ->whereRaw(EmployeeUnitAssignment::latestPrimarySqlCondition('employee_organizational_units', 'employee_organizational_units.employee_id'));
            });
        }

        if ($request->filled('year') && is_numeric($request->input('year'))) {
            $year = (int) $request->input('year');
            $yearExpr = DB::getDriverName() === 'pgsql'
                ? 'CAST(EXTRACT(YEAR FROM documents.document_date) AS INTEGER)'
                : "CAST(strftime('%Y', documents.document_date) AS INTEGER)";
            $query->whereRaw("{$yearExpr} = ?", [$year]);
        }

        if ($request->filled('linked_to')) {
            match ($request->input('linked_to')) {
                'decision' => $query->whereNotNull('documents.decision_id'),
                'qualification' => $query->whereNotNull('documents.qualification_id'),
                'contract' => $query->whereNotNull('documents.contract_id'),
                'general' => $query->whereNull('documents.decision_id')->whereNull('documents.qualification_id')->whereNull('documents.contract_id'),
                default => null,
            };
        }

        if ($request->filled('has_file')) {
            if ($request->input('has_file') === 'digital') {
                $query->whereHas('currentVersion', fn ($vq) => $vq->whereNotNull('storage_key')->where('storage_key', '!=', ''));
            } elseif ($request->input('has_file') === 'paper') {
                $query->whereDoesntHave('currentVersion', fn ($vq) => $vq->whereNotNull('storage_key')->where('storage_key', '!=', ''));
            }
        }

        if (! $isGlobalPrivileged) {
            $query->respectingConfidentiality($user);
        } elseif ($request->filled('confidential')) {
            $query->where('documents.is_confidential', $request->input('confidential') == '1');
        }

        return $query;
    }

    public function storeDirect(Request $request)
    {
        $user = AppUser::current($request);

        if ($user && $user->isSelfOnly()) {
            if (! $user->employee_id) {
                $err = 'حسابك غير مرتبط بسجل كادر لرفع الوثيقة.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $err], 422);
                }

                return back()->with('error', $err);
            }
            $request->merge(['employee_id' => $user->employee_id]);
        }

        $uploadedFile = $request->file('document_file');
        if ($uploadedFile instanceof UploadedFile && ! $uploadedFile->isValid()) {
            $errMsg = $this->translateUploadError($uploadedFile->getError());
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $errMsg, 'errors' => ['document_file' => [$errMsg]]], 422);
            }

            return back()->withInput()->withErrors(['document_file' => $errMsg]);
        }

        $empId = (string) $request->input('employee_id', '');
        $hasValidEmpUuid = Str::isUuid($empId);
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'document_type_id' => 'required|uuid|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'document_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'qualification_id' => [
                'nullable',
                'uuid',
                $hasValidEmpUuid
                    ? Rule::exists('employee_qualifications', 'qualification_id')
                        ->where(fn ($q) => $q->where('employee_id', $empId))
                    : 'exists:employee_qualifications,qualification_id',
            ],
            'decision_id' => [
                'nullable',
                'uuid',
                'exists:employee_decisions,decision_id',
                function ($attribute, $value, $fail) use ($empId, $hasValidEmpUuid) {
                    if ($value && $hasValidEmpUuid && ! DocumentStorageService::decisionBelongsToEmployee((string) $value, $empId)) {
                        $fail('القرار الإداري المحدد لا يخص الكادر المعني بالوثيقة.');
                    }
                },
            ],
            'contract_id' => [
                'nullable',
                'uuid',
                $hasValidEmpUuid
                    ? Rule::exists('contractor_contracts', 'contract_id')
                        ->where(fn ($q) => $q->where('employee_id', $empId))
                    : 'exists:contractor_contracts,contract_id',
            ],
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'is_confidential' => 'nullable|boolean',
        ], [
            'document_file.required' => 'يرجى اختيار ملف الوثيقة.',
            'document_file.uploaded' => 'تعذر رفع الملف إلى الخادم، تأكد من أن حجم الملف لا يتجاوز الحد المسموح ('.ini_get('upload_max_filesize').').',
            'document_file.mimes' => 'صيغة الملف غير مدعومة، الصيغ المسموحة: PDF, JPG, JPEG, PNG.',
            'document_file.max' => 'حجم الملف يتجاوز الحد الأقصى المسموح به (50 ميجابايت).',
        ]);

        $linkedEntities = collect([
            $validated['qualification_id'] ?? null,
            $validated['decision_id'] ?? null,
            $validated['contract_id'] ?? null,
        ])->filter(fn ($v) => ! empty($v))->count();

        if ($linkedEntities > 1) {
            $err = 'لا يمكن ربط الوثيقة بأكثر من كيان واحد (مؤهل أو قرار أو عقد فقط).';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['qualification_id' => [$err]]], 422);
            }

            return back()->withErrors([
                'qualification_id' => $err,
            ])->withInput();
        }

        $employee = Employee::findOrFail($validated['employee_id']);

        if ($user && ! $user->canAccessEmployee($employee)) {
            abort(403, 'غير مصرح لك بأرشفة وثيقة لموظف خارج نطاق وحدتك الإدارية.');
        }

        if ($request->boolean('is_confidential') && (! $user || ! $user->isSuperAdmin())) {
            abort(403, 'تصنيف الوثيقة كسرية محصور بمدير النظام فقط.');
        }

        $validated['is_confidential'] = ($user && $user->isSuperAdmin()) && $request->boolean('is_confidential');

        if ($user && ! $user->isSuperAdmin()) {
            $stagedFile = DocumentStorageService::stagePendingWorkflowDocument(
                $employee,
                $request->file('document_file'),
                ['pdf', 'jpg', 'jpeg', 'png'],
                'document_file'
            );
            $payload = array_merge($validated, [
                '_staged_file' => $stagedFile,
            ]);
            unset($payload['document_file']);

            $createdRequest = WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'document_upload',
                $payload,
                'documents',
                null,
                null,
                'طلب أرشفة وثيقة: '.($validated['document_title'] ?? 'وثيقة رسمية'),
                'document_attachment'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $user->user_id,
                $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null
            ));

            $msg = 'تم إرسال طلب أرشفة الوثيقة إلى سلسلة الاعتمادات، ولن تُعتمد فعلياً إلا بعد موافقة مدير النظام.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'pending_approval' => true, 'request_id' => $createdRequest->request_id, 'message' => $msg]);
            }

            return redirect()->route('archive.index')->with('success', $msg);
        }

        $storedDoc = DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), $validated);

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $employee->current_unit?->organizational_unit_id ? (string) $employee->current_unit->organizational_unit_id : null
        ));

        $msg = 'تمت أرشفة الوثيقة في المستودع الرقمي المحمي بنجاح وحفظ الملف إلكترونياً.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'document_id' => $storedDoc->document_id, 'employee_id' => $employee->employee_id]);
        }

        return redirect()->route('archive.index')
            ->with('success', $msg);
    }

    /**
     * تحديث البيانات الوصفية والربط وسرية الوثيقة الأرشيفية
     */
    public function updateMetadata(Request $request, string $docId)
    {
        $user = AppUser::current($request);
        $document = Document::with('employee')->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بتعديل بيانات وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        $validated = $request->validate([
            'document_type_id' => 'required|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'document_date' => 'nullable|date',
            'qualification_id' => 'nullable|exists:employee_qualifications,qualification_id',
            'decision_id' => 'nullable|exists:employee_decisions,decision_id',
            'contract_id' => 'nullable|exists:contractor_contracts,contract_id',
            'is_confidential' => 'nullable|boolean',
        ]);

        $linkedEntities = collect([
            $validated['qualification_id'] ?? null,
            $validated['decision_id'] ?? null,
            $validated['contract_id'] ?? null,
        ])->filter(fn ($v) => ! empty($v))->count();

        if ($linkedEntities > 1) {
            $err = 'لا يمكن ربط الوثيقة بأكثر من كيان واحد (مؤهل أو قرار أو عقد فقط).';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err, 'errors' => ['qualification_id' => [$err]]], 422);
            }

            return back()->withErrors([
                'qualification_id' => $err,
            ])->withInput();
        }

        // ضمان عدم ربط مؤهل أو قرار أو عقد يعود لكادر آخر
        if (! empty($validated['qualification_id'])) {
            $ownsQual = EmployeeQualification::where('qualification_id', $validated['qualification_id'])
                ->where('employee_id', $document->employee_id)
                ->exists();
            if (! $ownsQual) {
                return back()->withErrors(['qualification_id' => 'المؤهل المحدد لا يخص صاحب الوثيقة.'])->withInput();
            }
        }
        if (! empty($validated['decision_id']) && $document->employee_id) {
            if (! DocumentStorageService::decisionBelongsToEmployee((string) $validated['decision_id'], (string) $document->employee_id)) {
                return back()->withErrors(['decision_id' => 'القرار الإداري المحدد لا يخص صاحب الوثيقة.'])->withInput();
            }
        }
        if (! empty($validated['contract_id'])) {
            $ownsContract = ContractorContract::where('contract_id', $validated['contract_id'])
                ->where('employee_id', $document->employee_id)
                ->exists();
            if (! $ownsContract) {
                return back()->withErrors(['contract_id' => 'العقد المحدد لا يخص صاحب الوثيقة.'])->withInput();
            }
        }

        $old = [
            'document_type_id' => $document->document_type_id,
            'document_title' => $document->document_title,
            'document_date' => $document->document_date?->format('Y-m-d'),
            'qualification_id' => $document->qualification_id,
            'decision_id' => $document->decision_id,
            'contract_id' => $document->contract_id,
            'is_confidential' => (bool) $document->is_confidential,
        ];

        if ($user && ! $user->isSuperAdmin() && $request->has('is_confidential') && $request->boolean('is_confidential') !== (bool) $document->is_confidential) {
            abort(403, 'تعديل تصنيف سرية الوثيقة محصور بمدير النظام فقط.');
        }

        $newMetadata = [
            'document_type_id' => $validated['document_type_id'],
            'document_title' => trim($validated['document_title']),
            'document_date' => $validated['document_date'] ?? null,
            'qualification_id' => $validated['qualification_id'] ?? null,
            'decision_id' => $validated['decision_id'] ?? null,
            'contract_id' => $validated['contract_id'] ?? null,
            'is_confidential' => ($user && $user->isSuperAdmin())
                ? $request->boolean('is_confidential')
                : (bool) $document->is_confidential,
        ];

        if ($user && ! $user->isSuperAdmin()) {
            $createdRequest = WorkflowService::submitChangeRequest(
                $user,
                $document->employee,
                'document_upload',
                $newMetadata,
                'documents',
                (string) $document->document_id,
                $old,
                'طلب تعديل بيانات الوثيقة: '.$document->document_title,
                'modification'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $user->user_id,
                $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
            ));

            $msg = 'تم إرسال طلب تعديل بيانات الوثيقة إلى سلسلة الاعتمادات، ولن يُطبّق إلا بعد موافقة مدير النظام.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'pending_approval' => true, 'request_id' => $createdRequest->request_id, 'message' => $msg]);
            }

            return back()->with('success', $msg);
        }

        $document->update($newMetadata);

        AuditLogService::log('DOCUMENT_METADATA_UPDATE', 'documents', $document->document_id, $old, [
            'document_type_id' => $document->document_type_id,
            'document_title' => $document->document_title,
            'document_date' => $document->document_date?->format('Y-m-d'),
            'qualification_id' => $document->qualification_id,
            'decision_id' => $document->decision_id,
            'contract_id' => $document->contract_id,
            'is_confidential' => (bool) $document->is_confidential,
        ]);

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
        ));

        $msg = 'تم تحديث البيانات الوصفية للوثيقة بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'document_id' => $document->document_id, 'employee_id' => $document->employee_id]);
        }

        if ($request->input('redirect_to') === 'employee' && $document->employee_id) {
            return redirect()->route('employees.show', ['id' => $document->employee_id, 'tab' => 'docs'])
                ->with('success', 'تم تحديث البيانات الوصفية للوثيقة وربطها بنجاح.');
        }

        return back()->with('success', $msg);
    }

    public function uploadNewVersion(Request $request, $docId)
    {
        $user = AppUser::current($request);
        $document = Document::with('employee')->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بترقية وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        $uploadedFile = $request->file('document_file');
        if ($uploadedFile instanceof UploadedFile && ! $uploadedFile->isValid()) {
            return back()->withErrors([
                'document_file' => $this->translateUploadError($uploadedFile->getError()),
            ])->withInput();
        }

        $request->validate([
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ], [
            'document_file.required' => 'يرجى اختيار ملف الوثيقة.',
            'document_file.uploaded' => 'تعذر رفع الملف إلى الخادم، تأكد من أن حجم الملف لا يتجاوز الحد المسموح ('.ini_get('upload_max_filesize').').',
            'document_file.mimes' => 'صيغة الملف غير مدعومة، الصيغ المسموحة: PDF, JPG, JPEG, PNG.',
            'document_file.max' => 'حجم الملف يتجاوز الحد الأقصى المسموح به (50 ميجابايت).',
        ]);

        $version = DocumentStorageService::storeNewVersion($document, $request->file('document_file'));

        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
        ));

        $msg = "تم رفع النسخة الجديدة (الإصدار v{$version->version_number}) للوثيقة بنجاح وتحديث البصمة الرقمية.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'document_id' => $document->document_id]);
        }

        return back()->with('success', $msg);
    }

    /**
     * بيانات الإصدارات بصيغة JSON لعارض الوثائق المدمج (Stage 3).
     */
    public function viewerMeta(Request $request, string $docId)
    {
        if (! Str::isUuid($docId)) {
            abort(404);
        }

        $document = Document::with(['employee', 'documentType', 'versions'])->findOrFail($docId);
        $this->authorizeDocumentAccess(AppUser::current($request), $document);

        $versions = $document->versions->map(function (DocumentVersion $v): array {
            $physicalPath = DocumentStorageService::resolvePhysicalPath($v);
            $hasFile = $physicalPath !== null && file_exists($physicalPath);
            $fileSizeBytes = $hasFile ? (int) ($v->file_size_bytes ?: @filesize($physicalPath)) : 0;
            $sizeLabel = $hasFile
                ? ($fileSizeBytes >= 1048576
                    ? number_format($fileSizeBytes / 1048576, 1).' MB'
                    : ($fileSizeBytes > 0 ? number_format($fileSizeBytes / 1024, 0).' KB' : 'ملف رقمي'))
                : 'غير متوفر';

            return [
                'version_id' => $v->document_version_id,
                'version_number' => (int) $v->version_number,
                'is_current' => (bool) $v->is_current,
                'mime_type' => (string) ($v->mime_type ?? ''),
                'original_file_name' => (string) ($v->original_file_name ?? ''),
                'file_size_bytes' => $fileSizeBytes,
                'file_size_label' => $sizeLabel,
                'checksum_sha256' => (string) ($v->checksum_sha256 ?? ''),
                'uploaded_at' => $v->uploaded_at?->format('Y-m-d H:i') ?? '—',
                'has_file' => $hasFile,
                'preview_url' => route('archive.preview', $v->document_version_id, false),
                'download_url' => route('archive.download', $v->document_version_id, false),
            ];
        })->values();

        return response()->json([
            'document_id' => $document->document_id,
            'title' => $document->document_title,
            'type_name' => $document->documentType?->type_name_ar ?? 'وثيقة رسمية',
            'employee_name' => $document->employee?->full_name_ar,
            'employee_number' => $document->employee?->employee_number,
            'employee_url' => $document->employee ? route('employees.show', $document->employee->employee_id, false) : null,
            'versions' => $versions,
        ]);
    }

    public function preview(Request $request, $versionId)
    {
        $version = DocumentVersion::with('document.employee')->findOrFail($versionId);
        $this->authorizeDocumentVersionAccess($request, $version);

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if ($path && file_exists($path)) {
            $plainBytes = EncryptionAtRestService::decryptFileContents($path, 'document', $version->checksum_sha256);
            $actualMime = $this->detectMimeFromBytes($plainBytes);
            $isSafeInline = in_array($actualMime, ['application/pdf', 'image/jpeg', 'image/png'], true);

            $responseMime = $isSafeInline ? $actualMime : 'application/octet-stream';
            $dispositionType = $isSafeInline ? 'inline' : 'attachment';

            $rawName = (string) ($version->original_file_name ?: basename($path));
            $safeName = preg_replace('/[\r\n\x00"]/', '_', basename($rawName)) ?: 'document.bin';
            $encodedName = rawurlencode($safeName);

            $headers = [
                'Content-Type' => $responseMime,
                'Content-Length' => (string) strlen($plainBytes),
                'Content-Disposition' => "{$dispositionType}; filename=\"{$encodedName}\"; filename*=UTF-8''{$encodedName}",
                'Content-Security-Policy' => "default-src 'none'; script-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: blob:; object-src 'self'; frame-ancestors 'self'",
                'X-Frame-Options' => 'SAMEORIGIN',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ];

            return response($plainBytes, 200, $headers);
        }

        return response(
            '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><title>الملف غير متوفر</title></head>'
            .'<body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#334155;font-family:Cairo,Tahoma,sans-serif;font-size:14px;font-weight:700;">'
            .'الملف الإلكتروني غير متوفر على الخادم حالياً.'
            .'</body></html>',
            404
        )->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function download(Request $request, $versionId)
    {
        $version = DocumentVersion::with('document.employee')->findOrFail($versionId);
        $this->authorizeDocumentVersionAccess($request, $version);

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if ($path && file_exists($path)) {
            $plainBytes = EncryptionAtRestService::decryptFileContents($path, 'document', $version->checksum_sha256);
            $actualMime = $this->detectMimeFromBytes($plainBytes);
            $mime = in_array($actualMime, ['application/pdf', 'image/jpeg', 'image/png'], true)
                ? $actualMime
                : 'application/octet-stream';

            AuditLogService::log('DOCUMENT_DOWNLOAD', 'documents', $version->document_id, null, [
                'version_number' => $version->version_number,
                'file_name' => $version->original_file_name,
            ]);

            $headers = [
                'Content-Type' => $mime,
                'Content-Length' => (string) strlen($plainBytes),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ];

            $downloadName = DocumentStorageService::sanitizeDownloadFilename($version->original_file_name, 'document');

            return response()->streamDownload(function () use ($plainBytes) {
                echo $plainBytes;
            }, $downloadName, $headers);
        }

        return back()->with('error', "الملف الفيزيائي ({$version->original_file_name}) غير موجود على القرص، البصمة الرقمية المسجلة: ".substr((string) $version->checksum_sha256, 0, 16).'...');
    }

    /**
     * اعتماد نسخة أرشيفية سابقة كالإصدار الحالي الفعّال للوثيقة
     */
    public function activateVersion(Request $request, string $docId, string $versionId)
    {
        $user = AppUser::current($request);
        $document = Document::with('employee')->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بتعديل إصدار وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        $version = DocumentVersion::where('document_id', $document->document_id)
            ->where('document_version_id', $versionId)
            ->firstOrFail();

        if ($user && ! $user->isSuperAdmin()) {
            $createdRequest = WorkflowService::submitChangeRequest(
                $user,
                $document->employee,
                'document_upload',
                [
                    'document_id' => (string) $document->document_id,
                    'document_version_id' => (string) $version->document_version_id,
                    'version_number' => (int) $version->version_number,
                ],
                'document_versions',
                (string) $document->document_id,
                null,
                "طلب اعتماد الإصدار (v{$version->version_number}) للوثيقة: {$document->document_title}",
                'modification'
            );

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'change_requests',
                (string) $user->user_id,
                $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
            ));

            $msg = "تم إرسال طلب اعتماد الإصدار (v{$version->version_number}) إلى سلسلة الاعتمادات، ولن يُفعّل إلا بعد موافقة مدير النظام.";
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'pending_approval' => true, 'request_id' => $createdRequest->request_id, 'message' => $msg]);
            }

            return back()->with('success', $msg);
        }

        DB::transaction(function () use ($document, $version) {
            Document::where('document_id', $document->document_id)->lockForUpdate()->firstOrFail();
            $maxVersion = (int) DocumentVersion::where('document_id', $document->document_id)
                ->max('version_number');
            if ((int) $version->version_number < $maxVersion) {
                $version->update(['version_number' => $maxVersion + 1]);
            }
        });

        AuditLogService::log('DOCUMENT_VERSION_ACTIVATE', 'documents', $document->document_id, null, [
            'version_id' => $version->document_version_id,
            'version_number' => $version->version_number,
        ]);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
        ));

        $msg = "تم اعتماد الإصدار (v{$version->version_number}) كنسخة حالية للوثيقة بنجاح.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'document_id' => $document->document_id]);
        }

        return back()->with('success', $msg);
    }

    /**
     * حذف نسخة محددة من إصدارات وثيقة (مع منع حذف الإصدار الوحيد للوثيقة)
     */
    public function deleteVersion(Request $request, string $docId, string $versionId)
    {
        $this->authorizeSystemOwner();
        $user = AppUser::current($request);
        $document = Document::with(['employee'])->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بحذف إصدار وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        $onlyOneLeft = false;
        $old = null;

        DB::transaction(function () use ($document, $versionId, &$onlyOneLeft, &$old) {
            Document::where('document_id', $document->document_id)->lockForUpdate()->firstOrFail();
            $versions = DocumentVersion::where('document_id', $document->document_id)
                ->lockForUpdate()
                ->get();

            $version = $versions->firstWhere('document_version_id', $versionId);
            if (! $version) {
                abort(404);
            }

            if ($versions->count() <= 1) {
                $onlyOneLeft = true;

                return;
            }

            $old = $version->toArray();

            DocumentStorageService::deletePhysicalFileIfUnreferenced($version->storage_key, $version->document_version_id);
            $version->delete();
        });

        if ($onlyOneLeft) {
            $err = 'لا يمكن حذف الإصدار الوحيد للوثيقة؛ يمكنك حذف الوثيقة بالكامل بدلاً من ذلك.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $err], 422);
            }

            return back()->withErrors([
                'version' => $err,
            ]);
        }

        AuditLogService::log('DOCUMENT_VERSION_DELETE', 'document_versions', $versionId, $old, null);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null
        ));

        $msg = "تم حذف الإصدار (v{$old['version_number']}) بنجاح.";
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'document_id' => $document->document_id]);
        }

        return back()->with('success', $msg);
    }

    /**
     * حذف وثيقة مباشرة من المستودع الرقمي بكافة إصداراتها
     */
    public function destroyDocument(Request $request, string $docId)
    {
        $this->authorizeSystemOwner();
        $user = AppUser::current($request);
        $document = Document::with(['employee', 'versions'])->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بحذف وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        $empId = $document->employee_id ? (string) $document->employee_id : null;
        $unitId = $document->employee?->current_unit?->organizational_unit_id ? (string) $document->employee->current_unit->organizational_unit_id : null;

        if ($document->decision_id) {
            $hasOtherDoc = Document::where('decision_id', $document->decision_id)
                ->where('document_id', '!=', $document->document_id)
                ->exists();
            if (! $hasOtherDoc) {
                $err = 'لا يمكن حذف الوثيقة الوحيدة المرتبطة بالقرار الإداري؛ يجب أن يحتفظ كل قرار بوثيقة مرفقة واحدة على الأقل.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $err], 422);
                }

                return back()->withErrors(['document' => $err]);
            }
        }

        $old = [
            'document_title' => $document->document_title,
            'document_type_id' => $document->document_type_id,
            'employee_id' => $empId,
            'versions_count' => $document->versions->count(),
        ];

        DB::transaction(function () use ($document) {
            $lockedDoc = Document::where('document_id', $document->document_id)->lockForUpdate()->firstOrFail();
            $versions = DocumentVersion::where('document_id', $lockedDoc->document_id)->lockForUpdate()->get();
            foreach ($versions as $version) {
                DocumentStorageService::deletePhysicalFileIfUnreferenced($version->storage_key, $version->document_version_id);
                $version->delete();
            }
            $lockedDoc->delete();
        });

        AuditLogService::log('DOCUMENT_DELETE', 'documents', (string) $docId, $old, null);
        StaffConstants::clearStatsCache();

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'archive',
            $user?->user_id ? (string) $user->user_id : null,
            $unitId
        ));

        $msg = 'تم حذف الوثيقة وكافة إصداراتها من المستودع الرقمي بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $msg, 'employee_id' => $empId]);
        }

        $returnTo = (string) $request->input('return_to', '');
        $returnToParts = parse_url($returnTo);
        $archivePath = parse_url(route('archive.index'), PHP_URL_PATH);
        $isSafeArchiveReturn = is_array($returnToParts)
            && in_array($returnToParts['scheme'] ?? '', ['http', 'https'], true)
            && ($returnToParts['host'] ?? null) === $request->getHost()
            && ($returnToParts['path'] ?? null) === $archivePath
            && ! isset($returnToParts['user'], $returnToParts['pass']);

        return redirect()->to($isSafeArchiveReturn ? $returnTo : route('archive.index'))
            ->with('success', $msg);
    }

    private function authorizeDocumentMutation(?AppUser $user, Document $document, string $scopeMessage): void
    {
        if (! $user) {
            abort(401, 'يجب تسجيل الدخول أولاً.');
        }

        if ($document->employee) {
            if (! $user->canAccessEmployee($document->employee)) {
                abort(403, $scopeMessage);
            }
        } elseif (! $user->isSuperAdmin()) {
            abort(403, 'إدارة الوثائق العامة غير المرتبطة بكادر محصور بمدير النظام فقط.');
        }

        if ($document->is_confidential && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية.');
        }
    }

    private function authorizeDocumentVersionAccess(Request $request, DocumentVersion $version): void
    {
        $doc = $version->document;
        if (! $doc) {
            abort(404, 'الوثيقة المرتبطة بهذا الإصدار غير موجودة.');
        }

        $this->authorizeDocumentAccess(AppUser::current($request), $doc);
    }

    private function authorizeDocumentAccess(?AppUser $user, Document $doc): void
    {
        if (! $user) {
            abort(401, 'يجب تسجيل الدخول أولاً.');
        }

        $isOwnDocument = $doc->employee_id
            && $user->employee_id
            && (string) $doc->employee_id === (string) $user->employee_id;

        if (! $isOwnDocument && ! $user->hasPermission('archive.view')) {
            abort(403, 'عذراً! ليس لديك صلاحية كافية لعرض أو تنزيل وثائق هذا الموظف (يتطلب صلاحية: archive.view).');
        }

        if ($doc->employee) {
            if (! $user->canAccessEmployee($doc->employee)) {
                abort(403, 'غير مصرح لك بالوصول إلى وثائق تخص كادراً خارج نطاق صلاحيتك.');
            }
        } elseif (! $user->hasGlobalUnrestrictedAccess()) {
            abort(403, 'الوثائق العامة غير المرتبطة بكادر محصورة بالإدارة ذات النطاق العام فقط.');
        }

        if ($doc->is_confidential && ! $user->canAccessConfidentialDocument($doc)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية ولا يحق الاطلاع عليها إلا لمدير النظام أو صاحب الملف.');
        }
    }

    private function estimateTotalStorageBytes($filteredDocumentsQuery): int
    {
        $disk = Storage::disk(DocumentStorageService::diskName());
        $keys = DocumentVersion::whereIn(
            'document_id',
            $filteredDocumentsQuery->select('documents.document_id')
        )
            ->whereNotNull('storage_key')
            ->where('storage_key', '!=', '')
            ->limit(2000)
            ->pluck('storage_key');

        $total = 0;
        foreach ($keys as $key) {
            try {
                if ($disk->exists((string) $key)) {
                    $total += (int) $disk->size((string) $key);
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $total;
    }

    private function detectMimeFromBytes(string $bytes): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->buffer($bytes);

        return is_string($detected) && $detected !== '' ? strtolower($detected) : 'application/octet-stream';
    }

    private function translateUploadError(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE => 'حجم الملف يتجاوز الحد المسموح به في إعدادات الخادم ('.ini_get('upload_max_filesize').').',
            UPLOAD_ERR_FORM_SIZE => 'حجم الملف يتجاوز الحد الأقصى المسموح به في النموذج.',
            UPLOAD_ERR_PARTIAL => 'تم رفع جزء من الملف فقط، يرجى إعادة المحاولة.',
            UPLOAD_ERR_NO_FILE => 'لم يتم اختيار أي ملف للرفع.',
            UPLOAD_ERR_NO_TMP_DIR => 'مجلد الملفات المؤقتة (tmp) غير موجود في الخادم.',
            UPLOAD_ERR_CANT_WRITE => 'تعذر حفظ الملف على القرص، يرجى التحقق من صلاحيات المجلد.',
            UPLOAD_ERR_EXTENSION => 'أوقفت إحدى إضافات PHP عملية رفع الملف.',
            default => 'فشل رفع الملف (رمز الخطأ: '.$errorCode.').',
        };
    }
}
