<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Models\OrganizationalUnit;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\ArchiveComplianceService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Services\ReferenceCacheService;
use App\Services\XlsxSpreadsheetService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $isListMode = $request->anyFilled(['search', 'type_id', 'unit_id', 'year', 'has_file', 'linked_to', 'confidential'])
            || $request->input('view') === 'list';

        $baseVisibleQuery = Document::visibleTo($user);
        if (! $isGlobalPrivileged) {
            $baseVisibleQuery->where(function ($q) use ($user) {
                $q->where('documents.is_confidential', false);
                if ($user?->employee_id) {
                    $q->orWhere('documents.employee_id', $user->employee_id);
                }
            });
        }

        $filteredBaseQuery = $this->buildFilteredArchiveQuery($request, $user, $isGlobalPrivileged);

        $documents = $isListMode
            ? (clone $filteredBaseQuery)
                ->with([
                    'employee:employee_id,full_name_ar,employee_number',
                    'documentType:document_type_id,type_name_ar',
                    'currentVersion',
                    'qualification.level',
                    'decision.type',
                ])
                ->withCount('versions')
                ->orderByDesc('documents.created_at')
                ->paginate(25)
                ->withQueryString()
            : new LengthAwarePaginator([], 0, 25);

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
                    ->whereNull('eou.end_date');
            })
            ->select('eou.organizational_unit_id', DB::raw('COUNT(DISTINCT documents.document_id) as total'))
            ->groupBy('eou.organizational_unit_id')
            ->pluck('total', 'eou.organizational_unit_id');

        $staffCountsByUnit = DB::table('employee_organizational_units')
            ->whereNull('end_date')
            ->select('organizational_unit_id', DB::raw('COUNT(DISTINCT employee_id) as total'))
            ->groupBy('organizational_unit_id')
            ->pluck('total', 'organizational_unit_id');

        $totalDocsCount = (int) $docCountsByType->sum();
        $totalVersionsCount = (int) DocumentVersion::whereIn(
            'document_id',
            (clone $baseVisibleQuery)->select('documents.document_id')
        )->count();

        $filteredDocsCount = $isListMode ? $documents->total() : $totalDocsCount;
        $versionStats = DocumentVersion::whereIn(
            'document_id',
            (clone $filteredBaseQuery)->select('documents.document_id')
        )
            ->selectRaw('COUNT(*) as versions_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_current = true AND file_size_bytes > 0 THEN 1 ELSE 0 END), 0) as digital_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_current = true THEN file_size_bytes ELSE 0 END), 0) as total_bytes')
            ->first();

        $filteredVersionsCount = (int) ($versionStats->versions_count ?? 0);
        $filteredDigitalCount = (int) ($versionStats->digital_count ?? 0);
        $filteredPaperCount = max(0, $filteredDocsCount - $filteredDigitalCount);
        $filteredTotalBytes = (int) ($versionStats->total_bytes ?? 0);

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
                    ->whereNull('eou.end_date');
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

        return view('archive.index', compact(
            'isListMode',
            'documents',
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
            'isGlobalPrivileged'
        ));
    }

    public function unitEmployees(Request $request, string $unitId)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $unitIds = OrganizationalUnit::selfAndDescendantIds($unitId);

        $q = trim((string) $request->input('q', ''));
        $employees = Employee::visibleTo($user)
            ->approvedOnly()
            ->where('is_active_record', true)
            ->whereHas('unitAssignments', function ($uq) use ($unitIds) {
                $uq->whereIn('organizational_unit_id', $unitIds)->whereNull('end_date');
            })
            ->when($q !== '', fn ($query) => $query->search($q, false))
            ->withCount(['documents' => function ($dq) use ($user, $isGlobalPrivileged) {
                $dq->visibleTo($user);
                if (! $isGlobalPrivileged) {
                    $dq->where(function ($sub) use ($user) {
                        $sub->where('is_confidential', false);
                        if ($user?->employee_id) {
                            $sub->orWhere('employee_id', $user->employee_id);
                        }
                    });
                }
            }])
            ->orderBy('full_name_ar')
            ->paginate(25);

        return response()->json([
            'current_page' => $employees->currentPage(),
            'last_page' => $employees->lastPage(),
            'total' => $employees->total(),
            'data' => $employees->getCollection()->map(fn (Employee $emp) => [
                'employee_id' => $emp->employee_id,
                'full_name_ar' => $emp->full_name_ar,
                'employee_number' => $emp->employee_number,
                'documents_count' => (int) ($emp->documents_count ?? 0),
                'profile_url' => route('employees.show', $emp->employee_id, false),
            ])->values(),
        ]);
    }

    public function employeeDocuments(Request $request, string $employeeId)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $employee = Employee::visibleTo($user)->findOrFail($employeeId);

        $docsQuery = Document::visibleTo($user)
            ->where('employee_id', $employee->employee_id)
            ->with(['documentType:document_type_id,type_name_ar', 'currentVersion'])
            ->withCount('versions')
            ->orderByDesc('created_at');

        if (! $isGlobalPrivileged) {
            $docsQuery->where(function ($q) use ($user) {
                $q->where('is_confidential', false);
                if ($user?->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        $docs = $docsQuery->get()->map(function (Document $doc) use ($employee) {
            $v = $doc->currentVersion;
            $hasFile = $v && $v->file_size_bytes > 0;

            return [
                'document_id' => $doc->document_id,
                'document_title' => $doc->document_title,
                'type_id' => $doc->document_type_id,
                'type_name' => $doc->documentType?->type_name_ar ?? 'عام',
                'auto_link_number' => $doc->auto_link_number,
                'is_confidential' => (bool) $doc->is_confidential,
                'doc_date' => $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—'),
                'has_file' => $hasFile,
                'size_kb' => $hasFile ? (int) max(1, round($v->file_size_bytes / 1024)) : 0,
                'versions_count' => (int) ($doc->versions_count ?? 0),
                'preview_url' => $v ? route('archive.preview', $v->document_version_id, false) : null,
                'download_url' => $hasFile ? route('archive.download', $v->document_version_id, false) : null,
                'viewer' => $v ? [
                    'title' => $doc->document_title,
                    'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                    'autoLinkNumber' => $doc->auto_link_number,
                    'employeeName' => $employee->full_name_ar,
                    'employeeUrl' => route('employees.show', $employee->employee_id, false),
                    'versionId' => $v->document_version_id,
                    'versionNumber' => (int) $v->version_number,
                    'mimeType' => $v->mime_type,
                    'fileName' => $v->original_file_name,
                    'fileSizeBytes' => (int) $v->file_size_bytes,
                    'sha256' => $v->checksum_sha256,
                    'previewUrl' => route('archive.preview', $v->document_version_id, false),
                    'downloadUrl' => route('archive.download', $v->document_version_id, false),
                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                ] : null,
            ];
        })->values();

        return response()->json([
            'employee' => [
                'employee_id' => $employee->employee_id,
                'full_name_ar' => $employee->full_name_ar,
                'employee_number' => $employee->employee_number,
                'profile_url' => route('employees.show', $employee->employee_id, false),
            ],
            'documents' => $docs,
        ]);
    }

    public function export(Request $request, XlsxSpreadsheetService $xlsxService)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();
        $format = strtolower((string) $request->input('format', 'xlsx'));
        $query = $this->buildFilteredArchiveQuery($request, $user, $isGlobalPrivileged)
            ->with([
                'employee:employee_id,full_name_ar,employee_number',
                'employee.currentUnitAssignment.organizationalUnit:organizational_unit_id,unit_name_ar',
                'documentType:document_type_id,type_name_ar',
                'currentVersion',
            ])
            ->withCount('versions')
            ->orderByDesc('documents.created_at');

        $headers = [
            'عنوان الوثيقة',
            'التصنيف',
            'الكادر المعني',
            'الرقم الوظيفي',
            'الجهة / الوحدة',
            'رقم القيد الآلي',
            'تاريخ الوثيقة',
            'الحالة الرقمية',
            'عدد الإصدارات',
            'الحجم (KB)',
        ];

        $mapRow = static function (Document $doc): array {
            $ver = $doc->currentVersion;
            $hasFile = $ver && $ver->file_size_bytes > 0;

            return [
                $doc->document_title,
                $doc->documentType?->type_name_ar ?? 'عام',
                $doc->employee?->full_name_ar ?? 'سجل عام',
                $doc->employee?->employee_number ?? '—',
                $doc->employee?->currentUnitAssignment?->organizationalUnit?->unit_name_ar ?? '—',
                $doc->auto_link_number ?? '—',
                $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—'),
                $hasFile ? 'مؤرشف إلكترونياً' : 'قيد ورقي',
                (int) ($doc->versions_count ?? 0),
                $hasFile ? (int) round($ver->file_size_bytes / 1024) : 0,
            ];
        };

        if ($format === 'csv') {
            $filename = 'archive_documents_'.date('Ymd_His').'.csv';
            $safeHeaders = array_map(
                static fn (string $value): string => (string) XlsxSpreadsheetService::sanitizeSpreadsheetCell($value),
                $headers
            );

            return response()->streamDownload(function () use ($query, $safeHeaders, $mapRow): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $safeHeaders);
                $query->chunk(1000, function ($chunk) use ($out, $mapRow): void {
                    foreach ($chunk as $doc) {
                        $safeRow = array_map(
                            static fn (mixed $value): string => $value === null ? '' : (string) XlsxSpreadsheetService::sanitizeSpreadsheetCell($value),
                            $mapRow($doc)
                        );
                        fputcsv($out, $safeRow);
                    }
                });
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $rows = $query->limit(5000)->get()->map($mapRow)->all();
        $filename = 'archive_documents_'.date('Ymd_His').'.xlsx';

        return $xlsxService->downloadXlsx($filename, $headers, $rows, 'Archive Documents');
    }

    private function buildFilteredArchiveQuery(Request $request, ?AppUser $user, bool $isGlobalPrivileged)
    {
        $query = Document::visibleTo($user);

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                ArabicSearchService::whereNormalizedMatch($q, 'document_title', $s, true, 'where');
                ArabicSearchService::whereIdentifierMatch($q, 'auto_link_number', $s, 'or');
                $q->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
            });
        }

        if ($request->filled('type_id')) {
            $query->where('documents.document_type_id', $request->input('type_id'));
        }

        if ($request->filled('unit_id') && Str::isUuid((string) $request->input('unit_id'))) {
            $unitIds = OrganizationalUnit::selfAndDescendantIds((string) $request->input('unit_id'));
            $query->whereHas('employee.unitAssignments', function ($uq) use ($unitIds) {
                $uq->whereIn('organizational_unit_id', $unitIds)->whereNull('end_date');
            });
        }

        if ($request->filled('year') && is_numeric($request->input('year'))) {
            $year = (int) $request->input('year');
            $yearExpr = DB::getDriverName() === 'pgsql'
                ? 'CAST(EXTRACT(YEAR FROM COALESCE(documents.document_date, documents.created_at)) AS INTEGER)'
                : "CAST(strftime('%Y', COALESCE(documents.document_date, documents.created_at)) AS INTEGER)";
            $query->whereRaw("{$yearExpr} = ?", [$year]);
        }

        if ($request->filled('linked_to')) {
            match ($request->input('linked_to')) {
                'decision' => $query->whereNotNull('documents.decision_id'),
                'qualification' => $query->whereNotNull('documents.qualification_id'),
                'general' => $query->whereNull('documents.decision_id')->whereNull('documents.qualification_id'),
                default => null,
            };
        }

        if ($request->filled('has_file')) {
            if ($request->input('has_file') === 'digital') {
                $query->whereHas('currentVersion', fn ($vq) => $vq->where('file_size_bytes', '>', 0));
            } elseif ($request->input('has_file') === 'paper') {
                $query->whereDoesntHave('currentVersion', fn ($vq) => $vq->where('file_size_bytes', '>', 0));
            }
        }

        if (! $isGlobalPrivileged) {
            $query->where(function ($q) use ($user) {
                $q->where('documents.is_confidential', false);
                if ($user?->employee_id) {
                    $q->orWhere('documents.employee_id', $user->employee_id);
                }
            });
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
                return back()->with('error', 'حسابك غير مرتبط بسجل كادر لرفع الوثيقة.');
            }
            $request->merge(['employee_id' => $user->employee_id]);
        }

        $uploadedFile = $request->file('document_file');
        if ($uploadedFile instanceof UploadedFile && ! $uploadedFile->isValid()) {
            $errMsg = $this->translateUploadError($uploadedFile->getError());

            return back()->withInput()->withErrors(['document_file' => $errMsg]);
        }

        $empId = (string) $request->input('employee_id', '');
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'document_type_id' => 'required|uuid|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'document_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'qualification_id' => [
                'nullable',
                'uuid',
                Rule::exists('employee_qualifications', 'qualification_id')
                    ->where(fn ($q) => $q->where('employee_id', $empId)),
            ],
            'decision_id' => [
                'nullable',
                'uuid',
                'exists:employee_decisions,decision_id',
                function ($attribute, $value, $fail) use ($empId) {
                    if ($value && ! DocumentStorageService::decisionBelongsToEmployee((string) $value, $empId)) {
                        $fail('القرار الإداري المحدد لا يخص الكادر المعني بالوثيقة.');
                    }
                },
            ],
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
            'is_confidential' => 'nullable|boolean',
        ], [
            'document_file.required' => 'يرجى اختيار ملف الوثيقة.',
            'document_file.uploaded' => 'تعذر رفع الملف إلى الخادم، تأكد من أن حجم الملف لا يتجاوز الحد المسموح ('.ini_get('upload_max_filesize').').',
            'document_file.mimes' => 'صيغة الملف غير مدعومة، الصيغ المسموحة: PDF, JPG, JPEG, PNG.',
            'document_file.max' => 'حجم الملف يتجاوز الحد الأقصى المسموح به (50 ميجابايت).',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        if ($user && ! $user->canAccessEmployee($employee)) {
            abort(403, 'غير مصرح لك بأرشفة وثيقة لموظف خارج نطاق وحدتك الإدارية.');
        }

        DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), $validated);

        StaffConstants::clearStatsCache();

        return redirect()->route('archive.index')
            ->with('success', 'تمت أرشفة الوثيقة في المستودع الرقمي المحمي بنجاح وحفظ الملف إلكترونياً.');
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
            'auto_link_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'qualification_id' => 'nullable|exists:employee_qualifications,qualification_id',
            'decision_id' => 'nullable|exists:employee_decisions,decision_id',
            'is_confidential' => 'nullable|boolean',
        ]);

        // ضمان عدم ربط مؤهل أو قرار يعود لكادر آخر
        if (! empty($validated['qualification_id'])) {
            $ownsQual = EmployeeQualification::where('qualification_id', $validated['qualification_id'])
                ->where('employee_id', $document->employee_id)
                ->exists();
            if (! $ownsQual) {
                return back()->withErrors(['qualification_id' => 'المؤهل المحدد لا يخص صاحب الوثيقة.']);
            }
        }
        if (! empty($validated['decision_id']) && $document->employee_id) {
            if (! DocumentStorageService::decisionBelongsToEmployee((string) $validated['decision_id'], (string) $document->employee_id)) {
                return back()->withErrors(['decision_id' => 'القرار الإداري المحدد لا يخص صاحب الوثيقة.']);
            }
        }

        $old = [
            'document_type_id' => $document->document_type_id,
            'document_title' => $document->document_title,
            'auto_link_number' => $document->auto_link_number,
            'document_date' => $document->document_date?->format('Y-m-d'),
            'qualification_id' => $document->qualification_id,
            'decision_id' => $document->decision_id,
            'is_confidential' => (bool) $document->is_confidential,
        ];

        $document->update([
            'document_type_id' => $validated['document_type_id'],
            'document_title' => trim($validated['document_title']),
            'auto_link_number' => $validated['auto_link_number'] ?? null,
            'document_date' => $validated['document_date'] ?? null,
            'qualification_id' => $validated['qualification_id'] ?? null,
            'decision_id' => $validated['decision_id'] ?? null,
            'is_confidential' => $request->boolean('is_confidential'),
        ]);

        AuditLogService::log('DOCUMENT_METADATA_UPDATE', 'documents', $document->document_id, $old, [
            'document_type_id' => $document->document_type_id,
            'document_title' => $document->document_title,
            'auto_link_number' => $document->auto_link_number,
            'document_date' => $document->document_date?->format('Y-m-d'),
            'qualification_id' => $document->qualification_id,
            'decision_id' => $document->decision_id,
            'is_confidential' => (bool) $document->is_confidential,
        ]);

        StaffConstants::clearStatsCache();

        if ($request->input('redirect_to') === 'employee' && $document->employee_id) {
            return redirect()->route('employees.show', ['id' => $document->employee_id, 'tab' => 'docs'])
                ->with('success', 'تم تحديث البيانات الوصفية للوثيقة وربطها بنجاح.');
        }

        return back()->with('success', 'تم تحديث البيانات الوصفية للوثيقة بنجاح.');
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
            ]);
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

        return back()->with('success', "تم رفع النسخة الجديدة (الإصدار v{$version->version_number}) للوثيقة بنجاح وتحديث البصمة الرقمية.");
    }

    /**
     * مصفوفة اكتمال الأرشيف الرقمي والوثائق الناقصة لكل كادر ووحدة تنظيمية (Stage 3).
     */
    public function compliance(Request $request, ArchiveComplianceService $complianceService, XlsxSpreadsheetService $xlsxService)
    {
        $user = AppUser::current($request);
        $filters = $request->only(['search', 'unit_id', 'staff_type', 'status', 'page']);
        $exportType = $request->query('export');

        $analysis = $complianceService->analyze(
            $user,
            $filters,
            perPage: 25,
            paginate: ! $exportType
        );

        if ($exportType === 'csv' || $exportType === 'xlsx') {
            $headers = [
                'الرقم الوظيفي',
                'اسم الكادر',
                'التصنيف الوظيفي',
                'الوحدة التنظيمية',
                'القسم / الشعبة',
                'الهوية / الجواز',
                'الصورة الشخصية',
                'شهادة المؤهل',
                'قرار التعيين / الإداري',
                'نسبة الاكتمال (%)',
                'الحالة',
                'النواقص',
            ];

            $stateLabel = fn (string $st): string => match ($st) {
                'scanned' => 'مكتمل (إلكتروني)',
                'paper_only' => 'قيد ورقي',
                default => 'مفقود',
            };

            $exportRows = array_map(function (array $row) use ($stateLabel): array {
                $statusText = match ($row['status']) {
                    'complete' => 'مكتمل',
                    'empty' => 'فارغ',
                    default => 'غير مكتمل',
                };

                return [
                    $row['employee_number'] ?? '—',
                    $row['full_name_ar'],
                    $row['staff_type_label'],
                    $row['unit_name'],
                    $row['sub_unit_name'] ?? '—',
                    $stateLabel($row['pillars']['personal_id']),
                    $stateLabel($row['pillars']['photo']),
                    $stateLabel($row['pillars']['qualification_doc']),
                    $stateLabel($row['pillars']['decision_doc']),
                    $row['completion_pct'].'%',
                    $statusText,
                    empty($row['missing_labels']) ? 'لا يوجد' : implode('، ', $row['missing_labels']),
                ];
            }, $analysis['rows']);

            $filename = 'archive-compliance-'.now()->format('Y-m-d').'.'.$exportType;

            return $exportType === 'xlsx'
                ? $xlsxService->downloadXlsx($filename, $headers, $exportRows, 'Archive Compliance')
                : $xlsxService->streamCsv($filename, $headers, $exportRows);
        }

        $accessibleIds = $user?->accessibleUnitIds();
        $units = ReferenceCacheService::activeUnits()
            ->filter(fn ($u) => $accessibleIds === null || in_array($u->organizational_unit_id, $accessibleIds, true))
            ->values();

        return view('archive.compliance', [
            'summary' => $analysis['summary'],
            'unitBreakdown' => $analysis['unit_breakdown'],
            'rows' => $analysis['paginator'],
            'pillars' => ArchiveComplianceService::PILLARS,
            'units' => $units,
        ]);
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
            $hasFile = ((int) $v->file_size_bytes) > 0;
            $sizeLabel = $hasFile
                ? ($v->file_size_bytes >= 1048576
                    ? number_format($v->file_size_bytes / 1048576, 1).' MB'
                    : number_format($v->file_size_bytes / 1024, 0).' KB')
                : 'قيد ورقي';

            return [
                'version_id' => $v->document_version_id,
                'version_number' => (int) $v->version_number,
                'is_current' => (bool) $v->is_current,
                'mime_type' => (string) ($v->mime_type ?? ''),
                'original_file_name' => (string) ($v->original_file_name ?? ''),
                'file_size_bytes' => (int) ($v->file_size_bytes ?? 0),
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
            'auto_link_number' => $document->auto_link_number,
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
            $plainBytes = EncryptionAtRestService::decryptFileContents($path, 'document');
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
                'X-Frame-Options' => 'SAMEORIGIN',
                'X-Content-Type-Options' => 'nosniff',
            ];

            if ((bool) ($version->document?->is_confidential ?? false)) {
                $headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, private';
                $headers['Pragma'] = 'no-cache';
            } else {
                $headers['Cache-Control'] = 'private, max-age=3600';
            }

            return response($plainBytes, 200, $headers);
        }

        return view('archive.preview_placeholder', compact('version'));
    }

    public function download(Request $request, $versionId)
    {
        $version = DocumentVersion::with('document.employee')->findOrFail($versionId);
        $this->authorizeDocumentVersionAccess($request, $version);

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if ($path && file_exists($path)) {
            $plainBytes = EncryptionAtRestService::decryptFileContents($path, 'document');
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
            ];

            if ((bool) ($version->document?->is_confidential ?? false)) {
                $headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, private';
                $headers['Pragma'] = 'no-cache';
            }

            return response()->streamDownload(function () use ($plainBytes) {
                echo $plainBytes;
            }, $version->original_file_name, $headers);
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

        DB::transaction(function () use ($document, $version) {
            DocumentVersion::where('document_id', $document->document_id)->update(['is_current' => false]);
            $version->update(['is_current' => true]);
        });

        AuditLogService::log('DOCUMENT_VERSION_ACTIVATE', 'documents', $document->document_id, null, [
            'version_id' => $version->document_version_id,
            'version_number' => $version->version_number,
        ]);

        return back()->with('success', "تم اعتماد الإصدار (v{$version->version_number}) كنسخة حالية للوثيقة بنجاح.");
    }

    /**
     * حذف نسخة محددة من إصدارات وثيقة (مع منع حذف الإصدار الوحيد للوثيقة)
     */
    public function deleteVersion(Request $request, string $docId, string $versionId)
    {
        $user = AppUser::current($request);
        $document = Document::with(['employee', 'versions'])->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بحذف إصدار وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        if ($document->versions->count() <= 1) {
            return back()->withErrors([
                'version' => 'لا يمكن حذف الإصدار الوحيد للوثيقة؛ يمكنك حذف الوثيقة بالكامل بدلاً من ذلك.',
            ]);
        }

        $version = $document->versions->firstWhere('document_version_id', $versionId);
        if (! $version) {
            abort(404);
        }

        $wasCurrent = (bool) $version->is_current;
        $old = $version->toArray();

        DB::transaction(function () use ($document, $version, $wasCurrent) {
            DocumentStorageService::deletePhysicalFileIfUnreferenced($version->storage_key, $version->document_version_id);
            $version->delete();

            if ($wasCurrent) {
                $fallback = DocumentVersion::where('document_id', $document->document_id)
                    ->orderByDesc('version_number')
                    ->first();
                if ($fallback) {
                    $fallback->update(['is_current' => true]);
                }
            }
        });

        AuditLogService::log('DOCUMENT_VERSION_DELETE', 'document_versions', $versionId, $old, null);
        StaffConstants::clearStatsCache();

        return back()->with('success', "تم حذف الإصدار (v{$old['version_number']}) بنجاح.");
    }

    /**
     * حذف وثيقة مباشرة من المستودع الرقمي بكافة إصداراتها
     */
    public function destroyDocument(Request $request, string $docId)
    {
        $user = AppUser::current($request);
        $document = Document::with(['employee', 'versions'])->findOrFail($docId);

        $this->authorizeDocumentMutation($user, $document, 'غير مصرح لك بحذف وثيقة تخص كادراً خارج نطاق صلاحيتك.');

        DocumentStorageService::deleteDocument($document);
        StaffConstants::clearStatsCache();

        return redirect()->route('archive.index')
            ->with('success', 'تم حذف الوثيقة وإصداراتها من المستودع الرقمي بنجاح.');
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

        if ($doc->employee && ! $user->canAccessEmployee($doc->employee)) {
            abort(403, 'غير مصرح لك بالوصول إلى وثائق تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($doc->is_confidential && ! $user->canAccessConfidentialDocument($doc)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية ولا يحق الاطلاع عليها إلا لمدير النظام أو صاحب الملف.');
        }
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
