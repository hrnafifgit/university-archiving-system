<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Models\ChangeRequest;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Services\ArabicSearchService;
use App\Services\ReferenceCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * محرك البحث الفوري الشامل والسياقي (Ctrl+K + شريط الهاتف) المقيّد بصلاحيات ونطاق المستخدم.
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $raw = trim((string) $request->query('q', ''));
        $context = strtolower(trim((string) $request->query('context', 'all')));

        $allowedContexts = [
            'all',
            'employees',
            'reports_individual',
            'decisions',
            'archive',
            'master_data',
            'users',
            'users_matrix',
            'change_requests',
            'audit_logs',
        ];
        if (! in_array($context, $allowedContexts, true)) {
            $context = 'all';
        }

        $emptyGroups = [
            'employees' => [],
            'decisions' => [],
            'documents' => [],
            'units' => [],
            'users' => [],
            'change_requests' => [],
            'audit_logs' => [],
        ];

        if (! $user || mb_strlen($raw) < 2) {
            return response()->json([
                'query' => $raw,
                'context' => $context,
                'total' => 0,
                'groups' => $emptyGroups,
            ]);
        }

        $isOwner = $user->isSystemOwner();
        $canViewOwnProfile = $user->canViewOwnProfile();
        $canManageEmployees = $user->hasPermission('employees.view|employees.create|employees.update');
        $canReportsIndividual = $user->hasPermission('reports.view');
        $canSearchEmployees = $canManageEmployees || $canReportsIndividual || $canViewOwnProfile;
        $canManageDecisions = $user->hasPermission('decisions.view|decisions.create|decisions.update');
        $canArchive = $user->hasPermission('archive.view|archive.create|archive.update');
        $canSearchUnits = $context === 'master_data'
            ? ($user->isUniversityScoped() && $user->hasPermission('master_data.view'))
            : (! $user->isSelfOnly() && $user->hasPermission('employees.view|archive.view|reports.view|decisions.view|master_data.view'));
        $canChangeRequests = $user->hasPermission('change_requests.view|change_requests.approve');
        $canUsers = $isOwner && $user->hasPermission('users.view|roles.view');
        $canAuditLogs = $isOwner && $user->hasPermission('audit_logs.view');

        $isScoped = $context !== 'all';
        $groups = $emptyGroups;

        // 1. الكوادر / بيان الحالة (مقيّد بـ Employee::visibleTo: الصلاحية + النطاق الجغرافي + نوع الكادر)
        $shouldSearchEmployees = match ($context) {
            'employees' => $canManageEmployees,
            'reports_individual' => $canReportsIndividual,
            'all' => $canSearchEmployees,
            default => false,
        };
        if ($shouldSearchEmployees) {
            $groups['employees'] = Employee::visibleTo($user)
                ->approvedOnly()
                ->with([
                    'currentUnitAssignment.organizationalUnit',
                    'latestUnitAssignment.organizationalUnit',
                    'currentEmployment.employmentStatus',
                ])
                ->search($raw, false)
                ->orderBy('full_name_ar')
                ->limit($isScoped ? 10 : 6)
                ->get()
                ->map(function (Employee $emp) use ($context, $canManageEmployees, $user): array {
                    $isReportMode = $context === 'reports_individual';
                    $url = $isReportMode
                        ? route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id], false)
                        : ($canManageEmployees || $emp->employee_id === $user->employee_id
                            ? route('employees.show', $emp->employee_id, false)
                            : route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id], false));

                    $item = [
                        'id' => $emp->employee_id,
                        'title' => $emp->full_name_ar,
                        'subtitle' => trim(($emp->employee_number ?? '').' • '.($emp->current_unit?->unit_name_ar ?? 'بدون وحدة')),
                        'badge' => $emp->is_active_record ? 'نشط' : 'مؤرشف',
                        'url' => $url,
                    ];
                    if ($isReportMode) {
                        $item['action'] = 'individual_preview';
                    }

                    return $item;
                })
                ->values()
                ->all();
        }

        // 2. القرارات الإدارية (مقيّد بـ EmployeeDecision::visibleTo)
        $shouldSearchDecisions = match ($context) {
            'decisions' => $canManageDecisions,
            'all' => $canManageDecisions || $user->hasPermission('reports.view') || $canViewOwnProfile,
            default => false,
        };
        if ($shouldSearchDecisions) {
            $groups['decisions'] = EmployeeDecision::visibleTo($user)
                ->with([
                    'type',
                    'employees' => fn ($q) => $q->visibleTo($user),
                ])
                ->where(function ($sub) use ($raw, $user) {
                    ArabicSearchService::whereIdentifierMatch($sub, 'decision_number', $raw, 'where');
                    $sub->orWhereHas('employees', fn ($eq) => $eq->visibleTo($user)->search($raw, false));
                })
                ->orderByDesc('issue_date')
                ->limit($isScoped ? 10 : 5)
                ->get()
                ->map(function (EmployeeDecision $dec) use ($canManageDecisions): array {
                    $num = $dec->decision_number ?: '—';
                    $primaryEmp = $dec->employees->firstWhere('pivot.is_primary', true) ?? $dec->employees->first();

                    return [
                        'id' => $dec->decision_id,
                        'title' => 'قرار #'.$num.' — '.($dec->type?->type_name_ar ?? 'إداري'),
                        'subtitle' => ($primaryEmp?->full_name_ar ?? 'كادر')
                            .($dec->issue_date ? ' • '.$dec->issue_date->format('Y-m-d') : ''),
                        'badge' => $dec->effective_status_label,
                        'url' => $canManageDecisions
                            ? route('decisions.index', ['search' => $dec->decision_number ?: ($primaryEmp?->employee_number ?? '')], false)
                            : ($primaryEmp ? route('employees.show', $primaryEmp->employee_id, false) : '#'),
                    ];
                })
                ->values()
                ->all();
        }

        // 3. الوثائق المؤرشفة (مقيّد بـ Document::visibleTo + السرية الصارمة)
        $shouldSearchDocs = match ($context) {
            'archive' => $canArchive,
            'all' => $canArchive || $user->hasPermission('reports.view') || $canViewOwnProfile,
            default => false,
        };
        if ($shouldSearchDocs) {
            $docQuery = Document::visibleTo($user)
                ->respectingConfidentiality($user)
                ->with(['employee', 'documentType', 'currentVersion']);

            $groups['documents'] = $docQuery
                ->where(function ($sub) use ($raw, $user) {
                    ArabicSearchService::whereNormalizedMatch($sub, 'document_title', $raw, true, 'where');
                    $sub->orWhereHas('employee', fn ($eq) => $eq->visibleTo($user)->search($raw, false));
                })
                ->orderByDesc('document_date')
                ->limit($isScoped ? 10 : 5)
                ->get()
                ->map(function (Document $doc) use ($canArchive, $user): array {
                    $ver = $doc->currentVersion;
                    $canOpenDoc = $canArchive || (! empty($user->employee_id) && (string) $user->employee_id === (string) $doc->employee_id);
                    $viewerPayload = ($ver && $canOpenDoc) ? [
                        'title' => $doc->document_title,
                        'typeName' => $doc->documentType?->type_name_ar ?? 'وثيقة',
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
                        'badge' => $ver && ! empty($ver->storage_key) ? 'مؤرشف' : 'ورقي',
                        'url' => $canArchive
                            ? route('archive.index', ['search' => $doc->document_title], false)
                            : ($user->ownsEmployeeRecord((string) $doc->employee_id) ? route('profile.self', [], false) : '#'),
                        'viewer' => $viewerPayload,
                    ];
                })
                ->values()
                ->all();
        }

        // 4. الوحدات التنظيمية المصرح بها (مقيّد بـ accessibleUnitIds)
        $shouldSearchUnits = ($context === 'master_data' || $context === 'all') && $canSearchUnits;
        if ($shouldSearchUnits) {
            $accessibleUnitIds = $user->accessibleUnitIds();
            $normQuery = ArabicSearchService::normalize($raw);

            $activeUnitsList = ReferenceCacheService::activeUnits();
            $unitsById = $activeUnitsList->keyBy('organizational_unit_id');

            $groups['units'] = $activeUnitsList
                ->filter(function ($u) use ($accessibleUnitIds, $normQuery): bool {
                    if ($accessibleUnitIds !== null && ! in_array($u->organizational_unit_id, $accessibleUnitIds, true)) {
                        return false;
                    }
                    $normName = ArabicSearchService::normalize((string) $u->unit_name_ar);

                    return str_contains($normName, $normQuery);
                })
                ->take($isScoped ? 10 : 5)
                ->map(function ($u) use ($context, $canManageEmployees, $user, $unitsById): array {
                    $targetUrl = $context === 'master_data'
                        ? route('master_data.index', ['tab' => 'org_units', 'search' => $u->unit_name_ar], false)
                        : ($canManageEmployees
                            ? route('employees.index', ['unit_id' => $u->organizational_unit_id], false)
                            : ($user->hasPermission('archive.view|archive.create|archive.update')
                                ? route('archive.index', ['unit_id' => $u->organizational_unit_id], false)
                                : route('reports.index', ['type' => 'roster_19'], false)));

                    $parentName = $u->parent_unit_id ? ($unitsById->get($u->parent_unit_id)?->unit_name_ar ?? 'الهيكل التنظيمي') : 'الهيكل التنظيمي';

                    return [
                        'id' => $u->organizational_unit_id,
                        'title' => $u->unit_name_ar,
                        'subtitle' => $parentName,
                        'badge' => $u->unit_type_name,
                        'url' => $targetUrl,
                    ];
                })
                ->values()
                ->all();
        }

        // 5. حسابات المستخدمين (محصورة بمدير النظام الأعلى فقط)
        if (($context === 'users' || $context === 'users_matrix') && $canUsers) {
            $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = ArabicSearchService::likePattern($raw);

            $groups['users'] = AppUser::query()
                ->with(['employee:employee_id,full_name_ar,employee_number', 'roles:role_id,role_code,role_name', 'scopeUnit:organizational_unit_id,unit_name_ar'])
                ->where(function ($sub) use ($raw, $op, $pattern) {
                    $sub->where('username', $op, $pattern)
                        ->orWhereHas('employee', fn ($eq) => $eq->search($raw, false));
                })
                ->orderBy('username')
                ->limit(10)
                ->get()
                ->map(function (AppUser $u) use ($context): array {
                    $isMatrix = $context === 'users_matrix';
                    $roleName = $u->roles->pluck('role_name')->filter()->implode('، ') ?: 'بدون دور';
                    $scopeLabel = $u->scopeUnit?->unit_name_ar ?? ($u->scope_level === 'self' ? 'الملف الشخصي' : 'الجامعة ككل');
                    $displayName = $u->employee?->full_name_ar
                        ? ($u->employee->full_name_ar.' (@'.$u->username.')')
                        : $u->username;

                    $item = [
                        'id' => $u->user_id,
                        'title' => $displayName,
                        'subtitle' => trim($roleName.' • '.$scopeLabel),
                        'badge' => $u->is_active ? 'نشط' : 'معطل',
                        'url' => $isMatrix
                            ? route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $u->user_id], false)
                            : route('users.index', ['tab' => 'users', 'search' => $u->username], false),
                    ];

                    if (! $isMatrix) {
                        $attrs = $u->getAttributes();
                        $item['action'] = 'edit_user';
                        $item['update_url'] = route('users.update', $u->user_id, false);
                        $item['user'] = [
                            'user_id' => $u->user_id,
                            'username' => $u->username,
                            'full_name' => array_key_exists('full_name', $attrs) ? $attrs['full_name'] : $u->employee?->full_name_ar,
                            'email' => array_key_exists('email', $attrs) ? $attrs['email'] : null,
                            'is_active' => (bool) $u->is_active,
                            'force_password_change' => (bool) $u->force_password_change,
                            'is_locked' => $u->isLocked(),
                            'scope_level' => $u->scope_level,
                            'scope_unit_id' => $u->scope_unit_id,
                            'data_domain' => $u->data_domain ?? 'all',
                            'employee_id' => $u->employee_id,
                            'employee' => $u->employee ? [
                                'employee_id' => $u->employee->employee_id,
                                'full_name_ar' => $u->employee->full_name_ar,
                                'employee_number' => $u->employee->employee_number,
                            ] : null,
                            'roles' => $u->roles->map(static fn ($r) => [
                                'role_id' => $r->role_id,
                                'role_code' => $r->role_code,
                                'role_name' => $r->role_name,
                            ])->values()->all(),
                        ];
                    }

                    return $item;
                })
                ->values()
                ->all();
        }

        // 6. طلبات الاعتماد (مقيّد بـ ChangeRequest::visibleTo)
        if ($context === 'change_requests' && $canChangeRequests) {
            $isPgsql = DB::getDriverName() === 'pgsql';
            $op = $isPgsql ? 'ilike' : 'like';
            $pattern = ArabicSearchService::likePattern($raw);

            $groups['change_requests'] = ChangeRequest::visibleTo($user)
                ->with(['employee:employee_id,full_name_ar,employee_number', 'requestedBy:user_id,username'])
                ->where(function ($sub) use ($raw, $isPgsql, $op, $pattern) {
                    $sub->whereHas('employee', fn ($eq) => $eq->search($raw, false))
                        ->orWhereHas('requestedBy', fn ($uq) => $uq->where('username', $op, $pattern));
                    if ($isPgsql) {
                        $sub->orWhereRaw("requested_values->>'full_name_ar' ILIKE ?", [$pattern])
                            ->orWhereRaw("requested_values->>'employee_number' ILIKE ?", [$pattern]);
                    }
                })
                ->orderByDesc('submitted_at')
                ->limit(10)
                ->get()
                ->map(function (ChangeRequest $cr): array {
                    $empName = $cr->employee?->full_name_ar
                        ?? ($cr->requested_values['full_name_ar'] ?? 'طلب جديد');
                    $searchKey = $cr->employee?->employee_number
                        ?? $cr->employee?->full_name_ar
                        ?? ($cr->requested_values['employee_number'] ?? $cr->requested_values['full_name_ar'] ?? '');

                    return [
                        'id' => $cr->request_id,
                        'title' => $empName.' — '.$cr->request_type_label,
                        'subtitle' => ($cr->requestedBy?->username ? 'بواسطة '.$cr->requestedBy->username.' • ' : '')
                            .($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : ''),
                        'badge' => $cr->status_label,
                        'url' => route('change_requests.index', ['queue' => 'all', 'search' => $searchKey], false),
                    ];
                })
                ->values()
                ->all();
        }

        // 7. سجل التدقيق (محصور بمدير النظام الأعلى فقط)
        if ($context === 'audit_logs' && $canAuditLogs) {
            $isPgsql = DB::getDriverName() === 'pgsql';
            $op = $isPgsql ? 'ilike' : 'like';
            $pattern = ArabicSearchService::likePattern($raw);

            $matchingActions = [];
            foreach (AuditLog::ACTION_LABELS as $code => $label) {
                if (mb_stripos($label, $raw) !== false) {
                    $matchingActions[] = $code;
                }
            }
            $matchingEntities = [];
            foreach (AuditLog::ENTITY_LABELS as $entity => $label) {
                if (mb_stripos($label, $raw) !== false) {
                    $matchingEntities[] = $entity;
                }
            }

            $groups['audit_logs'] = AuditLog::query()
                ->with(['user:user_id,username'])
                ->where(function ($sub) use ($raw, $pattern, $op, $matchingActions, $matchingEntities) {
                    $sub->where('action_code', $op, $pattern)
                        ->orWhere('entity_name', $op, $pattern);
                    if (! empty($matchingActions)) {
                        $sub->orWhereIn('action_code', $matchingActions);
                    }
                    if (! empty($matchingEntities)) {
                        $sub->orWhereIn('entity_name', $matchingEntities);
                    }
                    $sub->orWhereHas('user', function ($uq) use ($raw, $pattern, $op) {
                        $uq->where('username', $op, $pattern)
                            ->orWhereHas('employee', fn ($eq) => $eq->search($raw, false));
                    });
                })
                ->latest('occurred_at')
                ->limit(10)
                ->get()
                ->map(function (AuditLog $log): array {
                    return [
                        'id' => $log->audit_log_id,
                        'title' => $log->actionLabel().' — '.$log->entityLabel(),
                        'subtitle' => ($log->user?->username ?? 'النظام')
                            .($log->occurred_at ? ' • '.$log->occurred_at->format('Y-m-d H:i') : ''),
                        'badge' => $log->actionResultLabel(),
                        'url' => route('audit_logs.index', ['search' => $log->user?->username ?? $log->action_code], false),
                    ];
                })
                ->values()
                ->all();
        }

        $total = array_sum(array_map('count', $groups));

        return response()->json([
            'query' => $raw,
            'context' => $context,
            'total' => $total,
            'groups' => $groups,
        ]);
    }
}
