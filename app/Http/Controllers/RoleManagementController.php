<?php

namespace App\Http\Controllers;

use App\Events\Realtime\UserDirectoryChanged;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\OrganizationalUnit;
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

        $allowedScopeKeys = $this->policy->allowedScopeKeys($role->default_scope_level === 'system' ? null : $role->default_scope_level);
        $validated = $request->validate([
            'role_id' => 'required|exists:app_roles,role_id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:app_permissions,permission_id',
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'default_scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
        ]);

        $previousScopeLevel = $role->effectiveScopeLevel();
        $permissionIds = $this->policy->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], $role);

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        if ($request->boolean('scope_configured') || $request->has('default_scope_level') || $request->has('default_scope_unit_id') || $request->has('allowed_staff_types')) {
            $isSuperAdminRole = $role->role_code === 'SUPER_ADMIN';
            $scopeLevel = $validated['default_scope_level'] ?? $role->effectiveScopeLevel();
            if ($scopeLevel === 'system') {
                return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            if ($isSuperAdminRole && $scopeLevel !== 'university') {
                return $this->liveErrorResponse($request, 'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN) عن مستوى الجامعة.');
            }

            $defaultUnitId = $scopeLevel === 'self'
                ? null
                : ($validated['default_scope_unit_id'] ?? $role->default_scope_unit_id);

            if ($scopeLevel === 'university' && empty($defaultUnitId)) {
                $defaultUnitId = OrganizationalUnit::rootUnitId();
            }

            if ($defaultUnitId && $scopeLevel !== 'self') {
                $unitObj = OrganizationalUnit::find($defaultUnitId);
                if (! $unitObj) {
                    return $this->liveErrorResponse($request, 'الوحدة التنظيمية المحددة غير موجودة.');
                }
                if ($unitError = $this->policy->validateUnitScopeAndSingleManager($unitObj->effectiveScopeLevel(), $defaultUnitId, false, true, null, $role->default_scope_unit_id)) {
                    return $this->liveErrorResponse($request, $unitError);
                }
                $scopeLevel = $unitObj->effectiveScopeLevel();
            }

            if ($isSuperAdminRole && $scopeLevel !== 'university') {
                return $this->liveErrorResponse($request, 'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN) عن مستوى الجامعة.');
            }

            $applyToAll = $request->boolean('apply_scope_to_users');
            if ($applyToAll && $scopeLevel !== 'self' && empty($defaultUnitId)) {
                return $this->liveErrorResponse($request, 'عند تفعيل تعميم النطاق على المستوى الحالي يجب تحديد الوحدة التنظيمية (الكلية أو الوحدة) المراد التعميم عليها.');
            }

            $permissionIds = $this->policy->filterMasterDataPermissionsForScope($permissionIds, $scopeLevel, $isSuperAdminRole);
            $staffTypes = $scopeLevel === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'] ?? $role->effectiveStaffTypes());
            $legacyDomain = $this->policy->deriveLegacyDomain($scopeLevel, $staffTypes);

            if (! $actingUser->isSuperAdmin()) {
                $this->policy->assertActorCanManageTargetScope($actingUser, $scopeLevel, $defaultUnitId, $staffTypes, $legacyDomain);
            }

            $role->permissions()->sync($permissionIds);
            $role->update([
                'default_scope_level' => $scopeLevel,
                'default_scope_unit_id' => $defaultUnitId,
                'allowed_staff_types' => $staffTypes,
            ]);

            $crossedSelfBoundary = $previousScopeLevel !== $scopeLevel
                && ($previousScopeLevel === 'self' || $scopeLevel === 'self');
            $upgradeStaleSelfUsers = $scopeLevel !== 'self' && $role->role_code === 'EMPLOYEE_SELF';

            if ($applyToAll || $crossedSelfBoundary || $upgradeStaleSelfUsers) {
                $roleUsers = $role->users()
                    ->with(['employee.currentUnitAssignment.organizationalUnit.unitType', 'employee.currentUnitAssignment.organizationalUnit.parent.unitType'])
                    ->withCount('roles')
                    ->get();
                foreach ($roleUsers as $rUser) {
                    if ((int) $rUser->roles_count > 1) {
                        continue;
                    }
                    if (! $applyToAll) {
                        $isStaleSelf = $upgradeStaleSelfUsers && $rUser->scope_level === 'self';
                        $matchesPreviousDefault = $crossedSelfBoundary && $rUser->scope_level === $previousScopeLevel;
                        if (! $isStaleSelf && ! $matchesPreviousDefault) {
                            continue;
                        }
                    }
                    $userUpdates = [
                        'scope_level' => $scopeLevel,
                        'allowed_staff_types' => $staffTypes,
                        'data_domain' => $legacyDomain,
                    ];
                    if ($scopeLevel === 'self') {
                        $userUpdates['scope_unit_id'] = null;
                        $userUpdates['is_unit_manager'] = false;
                    } elseif ($defaultUnitId) {
                        if ((string) $rUser->scope_unit_id !== (string) $defaultUnitId) {
                            $userUpdates['is_unit_manager'] = false;
                        }
                        $userUpdates['scope_unit_id'] = $defaultUnitId;
                    } elseif (empty($rUser->scope_unit_id)) {
                        $eligibleUnit = $this->policy->resolveNearestScopeEligibleUnit($rUser->employee?->current_unit);
                        if ($eligibleUnit) {
                            $userUpdates['scope_unit_id'] = $eligibleUnit->organizational_unit_id;
                        }
                    }
                    $rUser->update($userUpdates);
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

        $this->policy->rotateSecurityTokensForUsers($role->users()->pluck('app_users.user_id')->all());
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_ROLE_PERMISSIONS', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'permissions_count' => count($permissionIds),
            'default_scope_level' => $role->default_scope_level,
            'allowed_staff_types' => $role->allowed_staff_types,
        ]);

        RealtimeDispatcher::dispatch(new UserDirectoryChanged(
            'role_permissions_updated',
            null,
            (string) $role->role_id,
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
            'role_code' => 'required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code',
            'description' => 'nullable|string|max:500',
            'copy_from_role_id' => 'nullable|exists:app_roles,role_id',
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'default_scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $roleCode = strtoupper(trim($validated['role_code']));
        if (AppRole::where('role_code', $roleCode)->exists()) {
            return $this->liveErrorResponse(
                $request,
                'رمز الدور مستخدم مسبقاً.',
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles']),
                ['role_code' => 'رمز الدور مستخدم مسبقاً.']
            );
        }

        $defaultScope = $validated['default_scope_level'] ?? null;
        $defaultUnitId = $defaultScope === 'self'
            ? null
            : ($validated['default_scope_unit_id'] ?? ($defaultScope === 'university' ? OrganizationalUnit::rootUnitId() : null));
        if ($defaultUnitId && $defaultScope !== 'self') {
            $unitObj = OrganizationalUnit::find($defaultUnitId);
            if ($unitObj) {
                $defaultScope = $unitObj->effectiveScopeLevel();
            }
        }
        $defaultStaffTypes = isset($validated['allowed_staff_types'])
            ? StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'])
            : null;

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
                'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            ];
            if ($defaultScope !== null) {
                $rolePayload['default_scope_level'] = $defaultScope;
            }
            if ($defaultUnitId !== null || $defaultScope === 'self') {
                $rolePayload['default_scope_unit_id'] = $defaultUnitId;
            }
            if ($defaultStaffTypes !== null) {
                $rolePayload['allowed_staff_types'] = $defaultStaffTypes;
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

            RealtimeDispatcher::dispatch(new UserDirectoryChanged(
                'role_created',
                null,
                (string) $role->role_id,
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
            'role_code' => "required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code,{$role->role_id},role_id",
            'description' => 'nullable|string|max:500',
            'default_scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'default_scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $newCode = strtoupper(trim($validated['role_code']));
        if (array_key_exists($role->role_code, StaffConstants::ROLE_PROFILES) && $newCode !== $role->role_code) {
            return $this->liveErrorResponse(
                $request,
                "لا يمكن تغيير رمز الدور الأساسي للنظام ({$role->role_code}).",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            );
        }

        $updatePayload = [
            'role_name' => trim($validated['role_name']),
            'role_code' => $newCode,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
        ];

        $scopeChanged = false;
        if ($request->has('default_scope_level') || $request->has('default_scope_unit_id') || $request->has('allowed_staff_types')) {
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
            $targetUnitId = $targetScope === 'self'
                ? null
                : ($validated['default_scope_unit_id'] ?? ($targetScope === 'university' ? OrganizationalUnit::rootUnitId() : $role->default_scope_unit_id));
            if ($targetUnitId && $targetScope !== 'self') {
                $unitObj = OrganizationalUnit::find($targetUnitId);
                if ($unitObj) {
                    $targetScope = $unitObj->effectiveScopeLevel();
                }
            }
            $targetStaffTypes = $targetScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'] ?? $role->effectiveStaffTypes());

            $updatePayload['default_scope_level'] = $targetScope;
            $updatePayload['default_scope_unit_id'] = $targetUnitId;
            $updatePayload['allowed_staff_types'] = $targetStaffTypes;
            $scopeChanged = true;
        }

        $previousCode = $role->role_code;
        $role->update($updatePayload);

        if ($scopeChanged || $newCode !== $previousCode) {
            $this->policy->rotateSecurityTokensForUsers($role->users()->pluck('app_users.user_id')->all());
        }

        AuditLogService::log('UPDATE_APP_ROLE', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'role_name' => $role->role_name,
        ]);

        RealtimeDispatcher::dispatch(new UserDirectoryChanged(
            'role_updated',
            null,
            (string) $role->role_id,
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

        $role = AppRole::with('permissions')->withCount('users')->findOrFail($roleId);

        if (array_key_exists($role->role_code, StaffConstants::ROLE_PROFILES)) {
            return $this->liveErrorResponse(
                request(),
                "لا يمكن حذف الدور القياسي الأساسي ({$role->role_name}).",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            );
        }

        if ($role->users_count > 0) {
            return $this->liveErrorResponse(
                request(),
                "لا يمكن حذف الدور [{$role->role_name}] لارتباطه بـ ({$role->users_count}) مستخدمين؛ قم بتغيير أدوارهم أولاً.",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            );
        }

        DB::beginTransaction();
        try {
            $roleName = $role->role_name;
            $role->permissions()->detach();
            $role->delete();

            AuditLogService::log('DELETE_APP_ROLE', 'app_roles', $roleId, null, [
                'role_name' => $roleName,
            ]);

            DB::commit();

            RealtimeDispatcher::dispatch(new UserDirectoryChanged(
                'role_deleted',
                null,
                (string) $roleId,
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse(
                request(),
                "تم حذف الدور [{$roleName}] بنجاح.",
                route('users.index', ['tab' => 'matrix', 'mode' => 'roles']),
                ['role_id' => (string) $roleId]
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
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'ok' => true,
                'message' => $message,
                'redirect_url' => $redirectUrl,
            ], $payload));
        }

        return redirect()->to($redirectUrl)->with('success', $message);
    }

    /**
     * @param  array<string, string|list<string>>|null  $errors
     */
    private function liveErrorResponse(Request $request, string $message, ?string $redirectUrl = null, ?array $errors = null, int $status = 422): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_filter([
                'ok' => false,
                'message' => $message,
                'errors' => $errors,
            ], static fn ($v) => $v !== null), $status);
        }

        $redirect = ($redirectUrl ? redirect()->to($redirectUrl) : back())->withInput();

        return $errors !== null
            ? $redirect->withErrors($errors)
            : $redirect->with('error', $message);
    }
}
