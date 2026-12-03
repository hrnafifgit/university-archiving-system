<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\AppUser;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Rules\ValidFileSignature;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use App\Support\StaffConstants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * API v1 — الوثائق والأرشيف الرقمي
 *
 * GET /api/v1/documents                             — قائمة الوثائق (مع تصفية)
 * GET /api/v1/documents/{documentId}/versions       — نسخ وثيقة محددة
 * GET /api/v1/documents/versions/{versionId}        — معلومات نسخة
 * GET /api/v1/documents/versions/{versionId}/download — تنزيل الملف الموثق
 */
class ApiDocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $perPage = max(1, min((int) $request->input('per_page', 25), 100));

        $query = Document::with(['documentType', 'employee', 'versions'])
            ->visibleTo($user);

        if (! $user->canViewConfidentialDocuments()) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('is_confidential', false);
                if ($user->employee_id) {
                    $q->orWhere('employee_id', $user->employee_id);
                }
            });
        }

        if ($request->filled('employee_id') && Str::isUuid((string) $request->input('employee_id'))) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('document_type_id') && Str::isUuid((string) $request->input('document_type_id'))) {
            $query->where('document_type_id', $request->input('document_type_id'));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($term) {
                ArabicSearchService::whereNormalizedMatch($q, 'document_title', $term, true, 'where');
                ArabicSearchService::whereIdentifierMatch($q, 'auto_link_number', $term, 'or');
            });
        }

        $paginator = $query->orderBy('document_title')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => DocumentResource::collection($paginator->items()),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function versions(Request $request, string $documentId): JsonResponse
    {
        if (! Str::isUuid($documentId)) {
            return response()->json(['success' => false, 'message' => 'معرف الوثيقة غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $document = Document::with(['documentType', 'employee', 'versions'])
            ->visibleTo($user)
            ->where('document_id', $documentId)
            ->first();

        if (! $document) {
            return response()->json([
                'success' => false,
                'message' => 'الوثيقة غير موجودة أو لا تملك صلاحية الاطلاع عليها.',
            ], 404);
        }

        if ($this->isConfidentialBlocked($user, $document)) {
            return response()->json([
                'success' => false,
                'message' => 'هذه الوثيقة مصنفة كوثيقة سرية.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'document_id' => $documentId,
            'document_title' => $document->document_title,
            'document_type' => $document->documentType?->type_name_ar,
            'employee_name' => $document->employee?->full_name_ar,
            'versions' => $document->versions->map(fn ($v) => [
                'version_id' => $v->document_version_id,
                'version_number' => $v->version_number,
                'is_current' => (bool) $v->is_current,
                'original_file_name' => $v->original_file_name,
                'mime_type' => $v->mime_type,
                'file_size_bytes' => $v->file_size_bytes,
                'sha256_hash' => $v->checksum_sha256,
                'uploaded_at' => $v->uploaded_at?->toIso8601String(),
                'download_url' => url("/api/v1/documents/versions/{$v->document_version_id}/download"),
            ])->values(),
        ]);
    }

    public function versionInfo(Request $request, string $versionId): JsonResponse
    {
        if (! Str::isUuid($versionId)) {
            return response()->json(['success' => false, 'message' => 'معرف النسخة غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $version = DocumentVersion::with(['document.employee', 'document.documentType'])
            ->where('document_version_id', $versionId)
            ->first();

        if (! $version || ! $version->document) {
            return response()->json(['success' => false, 'message' => 'النسخة غير موجودة.'], 404);
        }

        if ($version->document->employee && ! $user->canAccessEmployee($version->document->employee)) {
            return response()->json(['success' => false, 'message' => 'غير مصرح.'], 403);
        }

        if ($this->isConfidentialBlocked($user, $version->document)) {
            return response()->json(['success' => false, 'message' => 'هذه الوثيقة مصنفة كوثيقة سرية.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'version_id' => $version->document_version_id,
                'version_number' => $version->version_number,
                'is_current' => (bool) $version->is_current,
                'original_file_name' => $version->original_file_name,
                'mime_type' => $version->mime_type,
                'file_size_bytes' => $version->file_size_bytes,
                'sha256_hash' => $version->checksum_sha256,
                'document_id' => $version->document->document_id,
                'document_title' => $version->document->document_title,
                'document_type' => $version->document->documentType?->type_name_ar,
                'employee_name' => $version->document->employee?->full_name_ar,
                'employee_number' => $version->document->employee?->employee_number,
                'uploaded_at' => $version->uploaded_at?->toIso8601String(),
                'download_url' => url("/api/v1/documents/versions/{$version->document_version_id}/download"),
            ],
        ]);
    }

    public function download(Request $request, string $versionId)
    {
        if (! Str::isUuid($versionId)) {
            return response()->json(['success' => false, 'message' => 'معرف النسخة غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $version = DocumentVersion::with(['document.employee'])
            ->where('document_version_id', $versionId)
            ->first();

        if (! $version || ! $version->document) {
            return response()->json(['success' => false, 'message' => 'النسخة غير موجودة.'], 404);
        }

        if ($version->document->employee && ! $user->canAccessEmployee($version->document->employee)) {
            return response()->json(['success' => false, 'message' => 'غير مصرح.'], 403);
        }

        if ($this->isConfidentialBlocked($user, $version->document)) {
            return response()->json(['success' => false, 'message' => 'هذه الوثيقة مصنفة كوثيقة سرية.'], 403);
        }

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if (! $path || ! file_exists($path)) {
            return response()->json(['success' => false, 'message' => 'الملف الفيزيائي غير موجود على القرص.'], 404);
        }

        try {
            $plainBytes = EncryptionAtRestService::decryptFileContents($path, 'document');
        } catch (\Throwable $e) {
            Log::error('API document decryption failed', [
                'version_id' => $versionId,
                'exception' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'تعذر فك تشفير محتوى الوثيقة.'], 500);
        }

        AuditLogService::log('API_DOCUMENT_DOWNLOAD', 'documents', $version->document_id, null, [
            'version_id' => $version->document_version_id,
            'version_number' => $version->version_number,
        ]);

        $fileName = $version->original_file_name ?: basename($path);
        $mime = $version->mime_type ?: 'application/octet-stream';

        return response()->streamDownload(function () use ($plainBytes) {
            echo $plainBytes;
        }, $fileName, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($plainBytes),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = AppUser::current($request);

        if ($user && $user->isSelfOnly()) {
            if (! $user->employee_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'حسابك غير مرتبط بسجل كادر لرفع الوثيقة.',
                ], 422);
            }
            $request->merge(['employee_id' => $user->employee_id]);
        }

        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,employee_id',
            'document_type_id' => 'required|uuid|exists:document_types,document_type_id',
            'document_title' => 'required|string|max:250',
            'auto_link_number' => 'nullable|string|max:100',
            'document_date' => 'nullable|date',
            'is_confidential' => 'nullable|boolean',
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        if ($user && ! $user->canAccessEmployee($employee)) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصرح لك بأرشفة وثيقة لموظف خارج نطاق وحدتك الإدارية.',
            ], 403);
        }

        $document = DocumentStorageService::storeEmployeeDocument($employee, $request->file('document_file'), $validated);
        $document->load(['documentType', 'employee', 'versions']);
        StaffConstants::clearStatsCache();

        return response()->json([
            'success' => true,
            'message' => 'تمت أرشفة الوثيقة عبر API بنجاح.',
            'data' => new DocumentResource($document),
        ], 201);
    }

    public function storeVersion(Request $request, string $documentId): JsonResponse
    {
        if (! Str::isUuid($documentId)) {
            return response()->json(['success' => false, 'message' => 'معرف الوثيقة غير صالح.'], 404);
        }

        $user = AppUser::current($request);
        $document = Document::with(['employee', 'documentType'])
            ->visibleTo($user)
            ->where('document_id', $documentId)
            ->first();

        if (! $document) {
            return response()->json([
                'success' => false,
                'message' => 'الوثيقة غير موجودة أو لا تملك صلاحية الوصول إليها.',
            ], 404);
        }

        if ($this->isConfidentialBlocked($user, $document)) {
            return response()->json([
                'success' => false,
                'message' => 'هذه الوثيقة مصنفة كوثيقة سرية.',
            ], 403);
        }

        $request->validate([
            'document_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:51200', new ValidFileSignature(['pdf', 'jpg', 'jpeg', 'png'])],
        ]);

        $version = DocumentStorageService::storeNewVersion(
            $document,
            $request->file('document_file'),
            'API_DOCUMENT_VERSION_UPGRADE'
        );
        StaffConstants::clearStatsCache();

        return response()->json([
            'success' => true,
            'message' => "تم رفع الإصدار الجديد (v{$version->version_number}) عبر API بنجاح.",
            'data' => [
                'version_id' => $version->document_version_id,
                'version_number' => $version->version_number,
                'is_current' => true,
                'original_file_name' => $version->original_file_name,
                'mime_type' => $version->mime_type,
                'file_size_bytes' => $version->file_size_bytes,
                'sha256_hash' => $version->checksum_sha256,
                'download_url' => url("/api/v1/documents/versions/{$version->document_version_id}/download"),
            ],
        ], 201);
    }

    private function isConfidentialBlocked(AppUser $user, Document $document): bool
    {
        if (! $document->is_confidential) {
            return false;
        }

        if ($user->canViewConfidentialDocuments()) {
            return false;
        }

        return $document->employee_id !== $user->employee_id;
    }
}
