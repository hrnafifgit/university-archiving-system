<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Services\ArabicSearchService;
use App\Services\ReferenceCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * محرك البحث الفوري الشامل (Ctrl+K) المقيّد بصلاحيات ونطاق المستخدم (Stage 4).
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $raw = trim((string) $request->query('q', ''));

        if (! $user || mb_strlen($raw) < 2) {
            return response()->json([
                'query' => $raw,
                'total' => 0,
                'groups' => [
                    'employees' => [],
                    'decisions' => [],
                    'documents' => [],
                    'units' => [],
                ],
            ]);
        }

        $isGlobalPrivileged = $user->canViewConfidentialDocuments();
        $canManageEmployees = $user->isSuperAdmin() || $user->hasPermission('employees.view|employees.create|employees.update') || $user->isSelfOnly();
        $canManageDecisions = $user->isSuperAdmin() || $user->hasPermission('decisions.view|decisions.create|decisions.update');
        $canArchive = $user->isSuperAdmin() || $user->hasPermission('archive.view|archive.create|archive.update') || $user->isSelfOnly();

        // 1. الكوادر
        $employees = Employee::visibleTo($user)
            ->approvedOnly()
            ->with(['currentUnitAssignment.organizationalUnit'])
            ->search($raw, false)
            ->orderBy('full_name_ar')
            ->limit(6)
            ->get()
            ->map(function (Employee $emp) use ($canManageEmployees): array {
                return [
                    'id' => $emp->employee_id,
                    'title' => $emp->full_name_ar,
                    'subtitle' => trim(($emp->employee_number ?? '').' • '.($emp->current_unit?->unit_name_ar ?? 'بدون وحدة')),
                    'badge' => $emp->is_active_record ? 'نشط' : 'مؤرشف',
                    'url' => $canManageEmployees || $emp->employee_id === session('logged_employee_id')
                        ? route('employees.show', $emp->employee_id, false)
                        : route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id], false),
                ];
            })
            ->values()
            ->all();

        // 2. القرارات الإدارية
        $decisions = [];
        if ($canManageDecisions || $user->hasPermission('reports.view') || $user->isSelfOnly()) {
            $decisions = EmployeeDecision::visibleTo($user)
                ->with(['type', 'employee'])
                ->where(function ($sub) use ($raw) {
                    ArabicSearchService::whereIdentifierMatch($sub, 'decision_number', $raw, 'where');
                    ArabicSearchService::whereNormalizedMatch($sub, 'notes', $raw, true, 'or');
                    $sub->orWhereHas('employee', fn ($eq) => $eq->search($raw, false));
                })
                ->orderByDesc('issue_date')
                ->limit(5)
                ->get()
                ->map(function (EmployeeDecision $dec) use ($canManageDecisions): array {
                    $num = $dec->decision_number ?: '—';

                    return [
                        'id' => $dec->decision_id,
                        'title' => 'قرار #'.$num.' — '.($dec->type?->type_name_ar ?? 'إداري'),
                        'subtitle' => ($dec->employee?->full_name_ar ?? 'كادر')
                            .($dec->issue_date ? ' • '.$dec->issue_date->format('Y-m-d') : ''),
                        'badge' => $dec->is_valid ? 'سارٍ' : 'منتهٍ',
                        'url' => $canManageDecisions
                            ? route('decisions.index', ['search' => $dec->decision_number ?: ($dec->employee?->employee_number ?? '')], false)
                            : ($dec->employee_id ? route('employees.show', $dec->employee_id, false) : '#'),
                    ];
                })
                ->values()
                ->all();
        }

        // 3. الوثائق المؤرشفة (مع حماية السرية الصارمة)
        $documents = [];
        if ($canArchive || $user->hasPermission('reports.view')) {
            $docQuery = Document::visibleTo($user)
                ->with(['employee', 'documentType', 'currentVersion']);

            if (! $isGlobalPrivileged) {
                $docQuery->where(function ($q) use ($user) {
                    $q->where('is_confidential', false);
                    if ($user->employee_id) {
                        $q->orWhere('employee_id', $user->employee_id);
                    }
                });
            }

            $documents = $docQuery
                ->where(function ($sub) use ($raw) {
                    ArabicSearchService::whereNormalizedMatch($sub, 'document_title', $raw, true, 'where');
                    ArabicSearchService::whereIdentifierMatch($sub, 'auto_link_number', $raw, 'or');
                    $sub->orWhereHas('employee', fn ($eq) => $eq->search($raw, false));
                })
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
                ->map(function (Document $doc): array {
                    $ver = $doc->currentVersion;
                    $viewerPayload = $ver ? [
                        'title' => $doc->document_title,
                        'typeName' => $doc->documentType?->type_name_ar ?? 'وثيقة',
                        'autoLinkNumber' => $doc->auto_link_number,
                        'employeeName' => $doc->employee?->full_name_ar,
                        'versionId' => $ver->document_version_id,
                        'versionNumber' => (int) $ver->version_number,
                        'mimeType' => $ver->mime_type,
                        'fileName' => $ver->original_file_name,
                        'fileSizeBytes' => (int) $ver->file_size_bytes,
                        'sha256' => $ver->checksum_sha256,
                        'previewUrl' => route('archive.preview', $ver->document_version_id, false),
                        'downloadUrl' => route('archive.download', $ver->document_version_id, false),
                        'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                    ] : null;

                    return [
                        'id' => $doc->document_id,
                        'title' => $doc->document_title,
                        'subtitle' => ($doc->documentType?->type_name_ar ?? 'عام')
                            .($doc->employee ? ' • '.$doc->employee->full_name_ar : ''),
                        'badge' => $ver && $ver->file_size_bytes > 0 ? 'مؤرشف' : 'ورقي',
                        'url' => route('archive.index', ['search' => $doc->document_title], false),
                        'viewer' => $viewerPayload,
                    ];
                })
                ->values()
                ->all();
        }

        // 4. الوحدات التنظيمية المصرح بها (من الكاش المرجعي)
        $units = [];
        if (! $user->isSelfOnly()) {
            $accessibleUnitIds = $user->accessibleUnitIds();
            $normQuery = ArabicSearchService::normalize($raw);

            $units = ReferenceCacheService::activeUnits()
                ->filter(function ($u) use ($accessibleUnitIds, $normQuery): bool {
                    if ($accessibleUnitIds !== null && ! in_array($u->organizational_unit_id, $accessibleUnitIds, true)) {
                        return false;
                    }
                    $normName = ArabicSearchService::normalize((string) $u->unit_name_ar);
                    $code = mb_strtolower((string) ($u->unit_code ?? ''), 'UTF-8');

                    return str_contains($normName, $normQuery) || str_contains($code, $normQuery);
                })
                ->take(5)
                ->map(function ($u) use ($canManageEmployees, $user): array {
                    $targetUrl = $canManageEmployees
                        ? route('employees.index', ['unit_id' => $u->organizational_unit_id], false)
                        : ($user->hasPermission('archive.view|archive.create|archive.update')
                            ? route('archive.compliance', ['unit_id' => $u->organizational_unit_id], false)
                            : route('reports.index', ['type' => 'roster_19'], false));

                    return [
                        'id' => $u->organizational_unit_id,
                        'title' => $u->unit_name_ar,
                        'subtitle' => ($u->unit_code ? $u->unit_code.' • ' : '').($u->parent?->unit_name_ar ?? 'الهيكل التنظيمي'),
                        'badge' => (string) $u->unit_type,
                        'url' => $targetUrl,
                    ];
                })
                ->values()
                ->all();
        }

        $total = count($employees) + count($decisions) + count($documents) + count($units);

        return response()->json([
            'query' => $raw,
            'total' => $total,
            'groups' => [
                'employees' => $employees,
                'decisions' => $decisions,
                'documents' => $documents,
                'units' => $units,
            ],
        ]);
    }
}
