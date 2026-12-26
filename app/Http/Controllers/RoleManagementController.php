<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\OrganizationalUnit;
use App\Models\Scopes\ActiveOnlyScope;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\UserAccessPolicyService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * وحدة تحكم إدارة الأدوار الوظيفية ومصفوفة الصلاحيات والبحث في المصفوفة.
 */
class RoleManagementController extends Controller
{
    public function __construct(private readonly UserAccessPolicyService $policy) {}

    public function callAction(string $method, array $parameters): mixed
    {
        $this->authorizeSystemOwner();

        return $this->{$method}(...array_values($parameters));
    }

    public function matrixSearch(Request $request)
    {
        $actingUser = AppUser::current($request);
        if (! $actingUser || ! $actingUser->isSuperAdmin()) {
            abort(403, 'البحث في مصفوفة الصلاحيات محصور بمدير النظام فقط.');
        }

        $q = trim((string) $request->get('q', ''));
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $pattern = ArabicSearchService::likePattern($q);

        $users = AppUser::with([
            'roles:role_id,role_name',
            'employee:employee_id,full_name_ar,employee_number',
            'scopeUnit:organizational_unit_id,unit_name_ar',
        ])
            ->when($q !== '', function ($query) use ($q, $op, $pattern) {
                $query->where(function ($sub) use ($q, $op, $pattern) {
                    $sub->where('username', $op, $pattern)
                        ->orWhereHas('employee', fn ($eq) => $eq->search($q, false))
                        ->orWhereHas('roles', fn ($rq) => $rq->where('role_name', $op, $pattern))
                        ->orWhereHas('scopeUnit', fn ($uq) => $uq->where('unit_name_ar', $op, $pattern));
                });
            })
            ->orderBy('username')
            ->limit(15)
            ->get();

        return response()->json($users->map(function (AppUser $u) {
            $parts = $u->matrixDisplayParts();

            return [
                'user_id' => $u->user_id,
                'name' => $parts['name'],
                'meta' => $parts['meta'],
                'label' => $u->matrix_display_label,
                'employee_number' => $u->employee?->employee_number,
                'url' => route('users.index', [
                    'tab' => 'matrix',
                    'mode' => 'users',
                    'user_id' => $u->user_id,
                ]),
            ];
        })->values());
    }

    public function updateRolePermissions(Request $request)
    {
        $actingUser = AppUser::current();
        if (! $actingUser || ! $actingUser->isSuperAdmin()) {
            abort(403, 'إدارة صلاحيات الأدوار محصورة بمدير النظام فقط.');
        }

        $role = AppRole::with('permissions')->findOrFail($request->input('role_id'));

        if ($request->input('default_scope_level') === 'system') {
            if ($role->role_code === 'SUPER_ADMIN') {
                $request->merge(['default_scope_level' => 'university']);
            } else {
                return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
        }

        $allowedScopeKeys = array_values(array_unique(array_merge(
            $this->policy->allowedScopeKeys($role->default_scope_level === 'system' ? null : $role->default_scope_level),
            ['unit', 'self']
        )));
        $validated = $request->validate([
            'role_id' => 'required|exists:app_roles,role_id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:app_permissions,permission_id',
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,academic,administrative,self',
        ]);

        $previousScopeLevel = $role->effectiveScopeLevel();
        $previousDomain = (string) ($role->data_domain ?? 'all');
        $oldRolePermissionIds = $role->permissions()->pluck('app_permissions.permission_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
        $roleScopeChanged = false;
        $updatedUserIds = [];
        $permissionIds = $this->policy->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], $role);

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        if ($request->boolean('scope_configured') || $request->has('default_scope_level') || $request->has('data_domain')) {
            $isSuperAdminRole = $role->role_code === 'SUPER_ADMIN';
            $scopeLevel = $validated['default_scope_level'] ?? $role->effectiveScopeLevel();
            if ($scopeLevel === 'self' && ! empty($validated['scope_unit_id'])) {
                return $this->liveErrorResponse($request, 'لا يمكن إسناد وحدة تنظيمية لدور على مستوى الملف الشخصي.', null, [
                    'scope_unit_id' => 'لا يمكن إسناد وحدة تنظيمية لدور على مستوى الملف الشخصي.',
                ]);
            }
            $selectedUnit = ($scopeLevel !== 'self' && ! empty($validated['scope_unit_id']))
                ? OrganizationalUnit::with('unitType')->find($validated['scope_unit_id'])
                : null;
            if ($scopeLevel !== 'self' && $selectedUnit) {
                $scopeLevel = $selectedUnit->effectiveScopeLevel();
            }
            if ($scopeLevel === 'unit') {
                return $this->liveErrorResponse($request, 'لا يمكن ترقية نطاق الوحدة تلقائياً؛ يرجى اختيار وحدة تنظيمية محددة لتعيين مستواها الفعلي.');
            }
            if ($scopeLevel === 'system') {
                return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            if ($isSuperAdminRole && $scopeLevel !== 'university') {
                return $this->liveErrorResponse($request, 'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN) عن مستوى الجامعة.');
            }

            $defaultUnitId = $selectedUnit?->organizational_unit_id
                ?? ($scopeLevel === 'university' ? OrganizationalUnit::rootUnitId() : null);
            $applyToAll = $request->boolean('apply_scope_to_users');

            $permissionIds = $this->policy->filterMasterDataPermissionsForScope($permissionIds, $scopeLevel, $isSuperAdminRole);
            $legacyDomain = $validated['data_domain'] ?? ($scopeLevel === 'self' ? 'self' : ($role->data_domain ?? 'all'));
            $staffTypes = $scopeLevel === 'self' ? [] : StaffConstants::normalizeStaffTypes(null, $legacyDomain);

            if (! $actingUser->isSuperAdmin()) {
                $this->policy->assertActorCanManageTargetScope($actingUser, $scopeLevel, $defaultUnitId, $staffTypes, $legacyDomain);
            }

            $role->permissions()->sync($permissionIds);
            $role->update([
                'default_scope_level' => $scopeLevel,
                'data_domain' => $legacyDomain,
            ]);
            $roleScopeChanged = ($previousScopeLevel !== $scopeLevel) || ($previousDomain !== (string) $legacyDomain);

            $crossedSelfBoundary = $previousScopeLevel !== $scopeLevel
                && ($previousScopeLevel === 'self' || $scopeLevel === 'self');

            if ($applyToAll || $crossedSelfBoundary) {
                $roleUsers = $role->users()
                    ->with(['employee.currentUnitAssignment.organizationalUnit.unitType', 'employee.currentUnitAssignment.organizationalUnit.parent.unitType'])
                    ->withCount('roles')
                    ->get();
                foreach ($roleUsers as $rUser) {
                    if ((int) $rUser->roles_count > 1) {
                        continue;
                    }
                    if (! $applyToAll) {
                        $matchesPreviousDefault = $crossedSelfBoundary && $rUser->scope_level === $previousScopeLevel;
                        if (! $matchesPreviousDefault) {
                            continue;
                        }
                    }
                    $userUpdates = [
                        'scope_level' => $scopeLevel,
                        'data_domain' => $legacyDomain,
                    ];
                    if ($scopeLevel === 'self') {
                        $userUpdates['scope_unit_id'] = null;
                    } elseif ($defaultUnitId) {
                        $userUpdates['scope_unit_id'] = $defaultUnitId;
                    } elseif (empty($rUser->scope_unit_id)) {
                        $eligibleUnit = $this->policy->resolveNearestScopeEligibleUnit($rUser->employee?->current_unit);
                        if ($eligibleUnit) {
                            $userUpdates['scope_unit_id'] = $eligibleUnit->organizational_unit_id;
                        }
                    }
                    $userChanged = (string) $rUser->scope_level !== (string) $userUpdates['scope_level']
                        || (string) ($rUser->data_domain ?? 'all') !== (string) $userUpdates['data_domain']
                        || (array_key_exists('scope_unit_id', $userUpdates) && (string) $rUser->scope_unit_id !== (string) $userUpdates['scope_unit_id']);
                    $rUser->update($userUpdates);
                    if ($userChanged) {
                        $updatedUserIds[] = (string) $rUser->user_id;
                    }
                }
            }
        } else {
            $permissionIds = $this->policy->filterMasterDataPermissionsForScope(
                $permissionIds,
                $role->effectiveScopeLevel(),
                $role->role_code === 'SUPER_ADMIN'
            );
            $role->permissions()->sync($permissionIds);
        }

        $newRolePermissionIds = collect($permissionIds)->map(fn ($id) => (string) $id)->unique()->sort()->values()->all();
        $rolePermissionsChanged = $oldRolePermissionIds !== $newRolePermissionIds;

        if ($rolePermissionsChanged || $roleScopeChanged) {
            $this->policy->invalidateUserSessions($role->users()->pluck('app_users.user_id')->all(), 'permissions');
        } elseif (! empty($updatedUserIds)) {
            $this->policy->invalidateUserSessions($updatedUserIds, 'permissions');
        }
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_ROLE_PERMISSIONS', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'permissions_count' => count($permissionIds),
            'default_scope_level' => $role->default_scope_level,
            'data_domain' => $role->data_domain,
        ]);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'users',
            $actingUser?->user_id ? (string) $actingUser->user_id : null
        ));

        return $this->liveSuccessResponse(
            $request,
            "تم تحديث مصفوفة الصلاحيات والنطاق للدور [{$role->role_name}] بنجاح.",
            route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id]),
            ['role_id' => (string) $role->role_id]
        );
    }

    public function storeRole(Request $request)
    {
        $actingUser = AppUser::current();
        if (! $actingUser || ! $actingUser->isSuperAdmin()) {
            abort(403, 'إنشاء الأدوار محصور بمدير النظام فقط.');
        }

        $allowedScopeKeys = array_keys(StaffConstants::assignableScopeLevels(false));

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:100', 'not_regex:/[\'"`<>]/', 'unique:app_roles,role_name'],
            'copy_from_role_id' => 'nullable|exists:app_roles,role_id',
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'data_domain' => 'nullable|in:all,academic,administrative,self',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
        ]);

        // توليد رمز برمجي داخلي فريد تلقائياً دون إلزام المستخدم بإدخاله
        do {
            $roleCode = 'CUSTOM_'.strtoupper(Str::random(8));
        } while (AppRole::where('role_code', $roleCode)->exists());

        $defaultScope = $validated['default_scope_level'] ?? null;
        $dataDomain = $validated['data_domain'] ?? ($defaultScope === 'self' ? 'self' : 'all');

        $copyIds = [];
        if (! empty($validated['copy_from_role_id'])) {
            $sourceRole = AppRole::with('permissions')->find($validated['copy_from_role_id']);
            if ($sourceRole) {
                $copyIds = $this->policy->filterOutSystemOnlyPermissions(
                    $sourceRole->permissions->pluck('permission_id')->all()
                );
            }
        }

        DB::beginTransaction();
        try {
            $rolePayload = [
                'role_name' => trim($validated['role_name']),
                'role_code' => $roleCode,
                'data_domain' => $dataDomain,
            ];
            if ($defaultScope !== null) {
                $rolePayload['default_scope_level'] = $defaultScope;
            }

            $role = AppRole::create($rolePayload);

            if (! empty($copyIds)) {
                $role->permissions()->sync($copyIds);
            }

            AuditLogService::log('CREATE_APP_ROLE', 'app_roles', $role->role_id, null, [
                'role_code' => $role->role_code,
                'role_name' => $role->role_name,
            ]);

            DB::commit();

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'users',
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse(
                $request,
                "تم إنشاء الدور [{$role->role_name}] بنجاح. يمكنك الآن تحديد صلاحياته في المصفوفة.",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id]),
                ['role_id' => (string) $role->role_id]
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to store app role', ['exception' => $e->getMessage()]);

            return $this->liveErrorResponse(
                $request,
                'تعذر إنشاء الدور حالياً، يرجى التحقق من عدم تكرار الاسم أو الرمز.',
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
            );
        }
    }

    public function updateRole(Request $request, string $roleId)
    {
        $actingUser = AppUser::current();
        if (! $actingUser || ! $actingUser->isSuperAdmin()) {
            abort(403, 'تعديل الأدوار محصور بمدير النظام فقط.');
        }

        $role = AppRole::with('permissions')->findOrFail($roleId);
        if ($request->input('default_scope_level') === 'system') {
            if ($role->role_code === 'SUPER_ADMIN') {
                $request->merge(['default_scope_level' => 'university']);
            } else {
                return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
        }
        $allowedScopeKeys = $this->policy->allowedScopeKeys($role->default_scope_level === 'system' ? null : $role->default_scope_level);

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:100', 'not_regex:/[\'"`<>]/', "unique:app_roles,role_name,{$role->role_id},role_id"],
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'data_domain' => 'nullable|in:all,academic,administrative,self',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
        ]);

        $updatePayload = [
            'role_name' => trim($validated['role_name']),
        ];

        $scopeChanged = false;
        if ($request->has('default_scope_level') || $request->has('data_domain')) {
            $targetScope = $validated['default_scope_level'] ?? $role->effectiveScopeLevel();
            if ($targetScope === 'system') {
                return $this->liveErrorResponse(
                    $request,
                    'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.',
                    route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                );
            }
            if ($role->role_code === 'SUPER_ADMIN' && $targetScope !== 'university') {
                return $this->liveErrorResponse(
                    $request,
                    'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN) عن مستوى الجامعة.',
                    route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                );
            }

            $targetDomain = $validated['data_domain'] ?? ($targetScope === 'self' ? 'self' : ($role->data_domain ?? 'all'));
            $scopeChanged = ($role->effectiveScopeLevel() !== $targetScope)
                || ((string) ($role->data_domain ?? 'all') !== (string) $targetDomain);
            $updatePayload['default_scope_level'] = $targetScope;
            $updatePayload['data_domain'] = $targetDomain;
        }

        $role->update($updatePayload);

        if ($scopeChanged) {
            $this->policy->invalidateUserSessions($role->users()->pluck('app_users.user_id')->all(), 'permissions');
        }

        AuditLogService::log('UPDATE_APP_ROLE', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'role_name' => $role->role_name,
        ]);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'users',
            $actingUser?->user_id ? (string) $actingUser->user_id : null
        ));

        return $this->liveSuccessResponse(
            $request,
            "تم تحديث بيانات الدور [{$role->role_name}] بنجاح.",
            route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id]),
            ['role_id' => (string) $role->role_id]
        );
    }

    public function destroyRole(string $roleId)
    {
        $actingUser = AppUser::current();
        if (! $actingUser || ! $actingUser->isSuperAdmin()) {
            abort(403, 'حذف الأدوار محصور بمدير النظام فقط.');
        }

        $role = AppRole::withoutGlobalScope(ActiveOnlyScope::class)
            ->with('permissions')
            ->withCount('users')
            ->findOrFail($roleId);

        // حماية أمنية أساسية لمنع قفل النظام عن مديره الوحيد
        if ($role->role_code === 'SUPER_ADMIN') {
            return $this->liveErrorResponse(
                request(),
                "لا يمكن حذف دور مدير النظام الأساسي ({$role->role_name}) لحماية النظام من فقدان صلاحية الإدارة.",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            );
        }

        $roleName = $role->role_name;
        $roleCode = $role->role_code;
        $targetActive = ! (bool) $role->is_active;

        DB::beginTransaction();
        try {
            $role->forceFill(['is_active' => $targetActive])->save();
            foreach ($role->users as $user) {
                AppUser::forgetAuthCache((string) $user->user_id);
            }

            AuditLogService::log('TOGGLE_APP_ROLE', 'app_roles', $roleId, [
                'role_code' => $roleCode,
                'role_name' => $roleName,
                'is_active' => ! $targetActive,
            ], ['is_active' => $targetActive]);

            DB::commit();

            $affectedUserIds = $role->users->pluck('user_id')->map(fn ($id) => (string) $id)->all();
            if (! empty($affectedUserIds)) {
                $this->policy->invalidateUserSessions($affectedUserIds, 'permissions');
            }
            StaffConstants::clearStatsCache();

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'users',
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse(
                request(),
                $targetActive
                    ? "تم إعادة تفعيل الدور [{$roleName}] بنجاح."
                    : "تم تعطيل الدور [{$roleName}] بنجاح.",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles']),
                [
                    'role_id' => (string) $roleId,
                    'is_active' => $targetActive,
                ]
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete app role', ['role_id' => $roleId, 'exception' => $e->getMessage()]);

            return $this->liveErrorResponse(
                request(),
                'تعذر حذف الدور لارتباطه بسجلات قائمة.',
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $roleId])
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function liveSuccessResponse(Request $request, string $message, string $redirectUrl, array $payload = []): JsonResponse|RedirectResponse
    {
        return $this->respondLiveSuccess($request, $message, $payload, $redirectUrl);
    }

    /**
     * @param  string|array<string, string|list<string>>|null  $redirectUrl
     * @param  array<string, string|list<string>>|null  $errors
     */
    private function liveErrorResponse(Request $request, string $message, string|array|null $redirectUrl = null, ?array $errors = null, int $status = 422): JsonResponse|RedirectResponse
    {
        if (is_array($redirectUrl) && $errors === null) {
            $errors = $redirectUrl;
            $redirectUrl = null;
        }

        return $this->respondLiveError($request, $message, $errors, $status, is_string($redirectUrl) ? $redirectUrl : null, []);
    }
}
