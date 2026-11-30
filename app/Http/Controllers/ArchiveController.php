<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeQualification;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\ArchiveComplianceService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Services\XlsxSpreadsheetService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $user = AppUser::current($request);
        $isGlobalPrivileged = $user && $user->canViewConfidentialDocuments();

        $query = Document::with(['employee', 'documentType', 'currentVersion', 'versions', 'qualification.level', 'decision.type'])
            ->visibleTo($user);

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $query->where(function ($q) use ($s) {
                ArabicSearchService::whereNormalizedMatch($q, 'document_title', $s, true, 'where');
                ArabicSearchService::whereIdentifierMatch($q, 'auto_link_number', $s, 'or');
                $q->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
            });
        }

        if ($request->filled('type_id')) {
            $query->where('document_type_id', $request->input('type_id'));
        }

        if (! $isGlobalPrivileged) {
            $query->where(function ($q) use ($user) {
                $q->where('is_confidential', false);
                if ($user?->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        if ($request->filled('confidential') && $isGlobalPrivileged) {
            $query->where('is_confidential', $request->input('confidential') == '1');
        }

        $documents = $query->orderByDesc('created_at')->paginate(20)->withQueryString();
        $documentTypes = ReferenceCacheService::documentTypes();

        $employees = Employee::visibleTo($user)
            ->approvedOnly()
            ->where('is_active_record', true)
            ->orderBy('full_name_ar')
            ->limit(1000)
            ->get(['employee_id', 'full_name_ar', 'employee_number']);

        $totalDocsCount = Document::visibleTo($user)->count();
        $totalVersionsCount = DocumentVersion::whereHas('document', fn ($q) => $q->visibleTo($user))->count();

        return view('archive.index', compact(
            'documents',
            'documentTypes',
            'employees',
            'totalDocsCount',
            'totalVersionsCount'
        ));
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

        if ($user && (! $document->employee || ! $user->canAccessEmployee($document->employee))) {
            abort(403, 'غير مصرح لك بتعديل بيانات وثيقة تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($document->is_confidential && $user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'غير مصرح لك بتعديل وثيقة سرية.');
        }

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

        if ($user && (! $document->employee || ! $user->canAccessEmployee($document->employee))) {
            abort(403, 'غير مصرح لك بترقية وثيقة تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($document->is_confidential && $user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية.');
        }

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
            $mime = $version->mime_type ?: (mime_content_type($path) ?: 'application/pdf');
            $originalName = $version->original_file_name ?: basename($path);

            return response()->file($path, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="'.rawurlencode($originalName).'"; filename*=UTF-8\'\''.rawurlencode($originalName),
                'X-Frame-Options' => 'SAMEORIGIN',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        return view('archive.preview_placeholder', compact('version'));
    }

    public function download(Request $request, $versionId)
    {
        $version = DocumentVersion::with('document.employee')->findOrFail($versionId);
        $this->authorizeDocumentVersionAccess($request, $version);

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if ($path && file_exists($path)) {
            AuditLogService::log('DOCUMENT_DOWNLOAD', 'documents', $version->document_id, null, [
                'version_number' => $version->version_number,
                'file_name' => $version->original_file_name,
            ]);

            return response()->download($path, $version->original_file_name);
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

        if ($user && (! $document->employee || ! $user->canAccessEmployee($document->employee))) {
            abort(403, 'غير مصرح لك بتعديل إصدار وثيقة تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($document->is_confidential && $user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية.');
        }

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

        if ($user && (! $document->employee || ! $user->canAccessEmployee($document->employee))) {
            abort(403, 'غير مصرح لك بحذف إصدار وثيقة تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($document->is_confidential && $user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية.');
        }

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

        if ($user && (! $document->employee || ! $user->canAccessEmployee($document->employee))) {
            abort(403, 'غير مصرح لك بحذف وثيقة تخص كادراً خارج نطاق صلاحيتك.');
        }

        if ($document->is_confidential && $user && ! $user->canAccessConfidentialDocument($document)) {
            abort(403, 'هذه الوثيقة مصنفة كوثيقة سرية.');
        }

        DocumentStorageService::deleteDocument($document);
        StaffConstants::clearStatsCache();

        return redirect()->route('archive.index')
            ->with('success', 'تم حذف الوثيقة وإصداراتها من المستودع الرقمي بنجاح.');
    }

    private function authorizeDocumentVersionAccess(Request $request, DocumentVersion $version): void
    {
        $doc = $version->document;
        if (! $doc) {
            return;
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
