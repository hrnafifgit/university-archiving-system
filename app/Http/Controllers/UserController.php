<?php

namespace App\Http\Controllers;

use App\Events\Realtime\UserDirectoryChanged;
use App\Events\Realtime\UserSecurityStateChanged;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Services\BrowseLimitService;
use App\Services\UserAccessPolicyService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function __construct(private readonly UserAccessPolicyService $policy) {}

    public function callAction(string $method, array $parameters): mixed
    {
        $this->authorizeSystemOwner();

        return $this->{$method}(...array_values($parameters));
    }

    public function index(Request $request)
    {
        $activeTab = $request->get('tab') === 'matrix' ? 'matrix' : 'users';
        $matrixMode = $request->get('mode') === 'users' ? 'users' : 'roles';
        $actingUser = AppUser::current($request);
        if ($activeTab === 'matrix' && (! $actingUser || ! $actingUser->isSuperAdmin())) {
            abort(403, 'عرض مصفوفة الصلاحيات محصور بمدير النظام فقط.');
        }

        $users = null;
        $usersActualTotal = 0;
        $usersCapReached = false;
        if ($activeTab === 'users') {
            $query = AppUser::with(['roles', 'directPermissions', 'scopeUnit', 'employee']);

            if ($actingUser && ! $actingUser->isSuperAdmin()) {
                $reservedCodes = array_merge(['SUPER_ADMIN'], AppUser::UNIVERSITY_ADMIN_ROLES);
                $hiddenScopes = $actingUser->isUniversityScoped() ? ['system'] : ['system', 'university'];
                $query->whereNotIn('scope_level', $hiddenScopes)
                    ->whereDoesntHave('roles', fn ($rq) => $rq->whereIn('role_code', $reservedCodes));

                $allowedUnits = $actingUser->accessibleUnitIds();
                if ($allowedUnits !== null) {
                    $query->where(function ($uq) use ($allowedUnits) {
                        $uq->whereIn('scope_unit_id', $allowedUnits)
                            ->orWhereHas('employee.unitAssignments', fn ($ea) => $ea->whereIn('organizational_unit_id', $allowedUnits));
                    });
                }
            }

            if ($request->filled('search')) {
                $s = trim($request->search);
                $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(function ($q) use ($s, $op) {
                    $q->where('username', $op, ArabicSearchService::likePattern($s))
                        ->orWhereHas('employee', fn ($eq) => $eq->search($s, false));
                });
            }

            if ($request->filled('role_code')) {
                $roleCode = $request->role_code;
                $query->whereHas('roles', fn ($q) => $q->where('role_code', $roleCode));
            }

            if ($request->filled('scope_level')) {
                $query->where('scope_level', $request->scope_level);
            }

            if ($request->filled('status') && in_array($request->status, ['active', 'inactive'], true)) {
                $query->where('is_active', $request->status === 'active');
            }

            $pagedUsers = BrowseLimitService::paginate($query->latest('created_at'), $request, 20);
            $users = $pagedUsers['paginator'];
            $usersActualTotal = $pagedUsers['actualTotal'];
            $usersCapReached = $pagedUsers['capReached'];
        }

        $rolesQuery = AppRole::orderBy('role_name');
        if ($activeTab === 'matrix') {
            $rolesQuery->with('permissions')->withCount('users');
        }
        $roles = $rolesQuery->get();
        $permissions = $activeTab === 'matrix'
            ? AppPermission::orderBy('sort_order')->orderBy('screen_name')->orderBy('operation_name')->get()
            : collect();

        $selectedRoleId = $request->get('role_id');
        if (! $selectedRoleId || ! $roles->contains('role_id', $selectedRoleId)) {
            $selectedRoleId = $roles->first()?->role_id;
        }

        $matrixUserWith = [
            'roles.permissions',
            'directPermissions',
            'employee:employee_id,full_name_ar,employee_number',
            'scopeUnit:organizational_unit_id,unit_name_ar',
        ];
        $activeMatrixUser = null;
        if ($activeTab === 'matrix') {
            $requestedUserId = (string) $request->get('user_id', '');
            if ($requestedUserId !== '' && Str::isUuid($requestedUserId)) {
                $activeMatrixUser = AppUser::with($matrixUserWith)->find($requestedUserId);
            }
            if (! $activeMatrixUser) {
                $activeMatrixUser = AppUser::with($matrixUserWith)->orderBy('username')->first();
            }
        }
        $selectedUserId = $activeMatrixUser?->user_id;

        $existingUnitIds = collect();
        if ($users) {
            $existingUnitIds = $users->pluck('scope_unit_id')->filter();
        } elseif ($activeMatrixUser?->scope_unit_id) {
            $existingUnitIds = collect([$activeMatrixUser->scope_unit_id]);
        }

        $units = $activeTab === 'users' || $activeTab === 'matrix'
            ? OrganizationalUnit::query()
                ->where(function ($q) use ($existingUnitIds) {
                    $q->whereHas('unitType', fn ($ut) => $ut->where('is_scope_enabled', true));
                    if ($existingUnitIds->isNotEmpty()) {
                        $q->orWhereIn('organizational_unit_id', $existingUnitIds->unique()->all());
                    }
                })
                ->when(
                    $actingUser && ! $actingUser->isSuperAdmin() && $actingUser->accessibleUnitIds() !== null,
                    fn ($q) => $q->whereIn('organizational_unit_id', $actingUser->accessibleUnitIds())
                )
                ->with(['unitType:unit_type_id,type_name_ar,type_name_en,is_scope_enabled,scope_level', 'activeManager:user_id,username,scope_unit_id'])
                ->orderByRaw('CASE WHEN parent_unit_id IS NULL THEN 0 ELSE 1 END ASC')
                ->orderBy('unit_name_ar')
                ->get()
            : collect();

        $rootUnitId = OrganizationalUnit::rootUnitId();
        $assignableScopeLevels = StaffConstants::assignableScopeLevels(false);
        $allScopeLevels = $assignableScopeLevels;

        $stats = ['total_users' => 0, 'active_users' => 0, 'system_admins' => 0, 'total_roles' => 0];
        if ($activeTab === 'users') {
            $userCounts = DB::table('app_users')
                ->selectRaw('COUNT(*) AS total_users')
                ->selectRaw('SUM(CASE WHEN is_active THEN 1 ELSE 0 END) AS active_users')
                ->first();

            $stats = [
                'total_users' => (int) $userCounts->total_users,
                'active_users' => (int) $userCounts->active_users,
                'system_admins' => AppUser::whereHas('roles', fn ($rq) => $rq->where('role_code', 'SUPER_ADMIN'))->count(),
                'total_roles' => AppRole::count(),
            ];
        }

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            $html = view('users.partials._workspace', compact(
                'users',
                'usersActualTotal',
                'usersCapReached',
                'roles',
                'permissions',
                'activeMatrixUser',
                'activeTab',
                'matrixMode',
                'selectedRoleId',
                'selectedUserId',
                'units',
                'rootUnitId',
                'assignableScopeLevels',
                'allScopeLevels',
                'stats'
            ))->render();

            return response()->json([
                'ok' => true,
                'html' => $html,
                'total' => $users ? (int) $users->total() : 0,
            ]);
        }

        return view('users.index', compact(
            'users',
            'usersActualTotal',
            'usersCapReached',
            'roles',
            'permissions',
            'activeMatrixUser',
            'activeTab',
            'matrixMode',
            'selectedRoleId',
            'selectedUserId',
            'units',
            'rootUnitId',
            'assignableScopeLevels',
            'allScopeLevels',
            'stats'
        ));
    }

    public function employeesSearch(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $currentUser = AppUser::current($request);
        $excludeUserId = trim((string) $request->get('exclude_user_id', ''));

        $employees = Employee::query()
            ->with([
                'currentUnitAssignment.organizationalUnit.parent.unitType',
                'currentUnitAssignment.organizationalUnit.unitType',
                'latestUnitAssignment.organizationalUnit.parent.unitType',
                'latestUnitAssignment.organizationalUnit.unitType',
            ])
            ->active()
            ->visibleTo($currentUser)
            ->whereNotExists(function ($sub) use ($excludeUserId) {
                $sub->selectRaw('1')
                    ->from('app_users')
                    ->whereColumn('app_users.employee_id', 'employees.employee_id');
                if ($excludeUserId !== '' && Str::isUuid($excludeUserId)) {
                    $sub->where('app_users.user_id', '!=', $excludeUserId);
                }
            })
            ->search($q, false)
            ->orderBy('full_name_ar')
            ->limit(20)
            ->get(['employee_id', 'full_name_ar', 'employee_number']);

        return response()->json($employees->map(function (Employee $emp) {
            $unit = $emp->current_unit;
            $eligibleUnit = $this->policy->resolveNearestScopeEligibleUnit($unit);

            return [
                'employee_id' => $emp->employee_id,
                'full_name_ar' => $emp->full_name_ar,
                'employee_number' => $emp->employee_number,
                'unit_id' => $unit?->organizational_unit_id,
                'unit_name' => $unit?->unit_name_ar,
                'scope_eligible_unit_id' => $eligibleUnit?->organizational_unit_id,
                'scope_eligible_unit_name' => $eligibleUnit?->unit_name_ar,
            ];
        })->values());
    }

    public function store(Request $request)
    {
        if ($request->filled('username')) {
            $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        }

        $preRoleIds = $request->filled('role_id')
            ? [$request->input('role_id')]
            : (array) $request->input('role_ids', []);
        if ($request->input('scope_level') === 'system' && $this->policy->hasSuperAdminRoleId($preRoleIds)) {
            $request->merge(['scope_level' => 'university']);
        }

        $allowedScopeKeys = array_keys(StaffConstants::assignableScopeLevels(false));

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:app_users,username'],
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'role_id' => 'nullable|exists:app_roles,role_id',
            'role_ids' => 'required_without:role_id|array|min:1',
            'role_ids.*' => 'exists:app_roles,role_id',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'is_unit_manager' => 'nullable|boolean',
            'data_domain' => 'nullable|in:all,self,academic,administrative,contractor,academic_and_contractor,dispatched,legal',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
            'employee_id' => 'nullable|exists:employees,employee_id|unique:app_users,employee_id',
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
            'session_timeout_minutes' => 'nullable|integer|min:1|max:1440',
        ], [
            'username.regex' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام ونقاط أو شرطات فقط بدون مسافات أو علامات خاصة.',
        ]);

        $actingUser = AppUser::current();
        if (! $actingUser) {
            abort(403);
        }

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->policy->hasSuperAdminRoleId($roleIds);
        $hasReservedAdminRole = $this->policy->hasReservedAdminRoleId($roleIds);
        $hasSelfRole = $this->policy->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');

        if ($hasSuperRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'تعيين دور مدير النظام (SUPER_ADMIN) محصور بمدير النظام فقط.');
        }

        if ($hasReservedAdminRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'تعيين الأدوار الإدارية العليا محصور بمدير النظام فقط.');
        }

        if ($hasSuperRole && $hasSelfRole) {
            return $this->liveErrorResponse($request, 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.', [
                'role_ids' => 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.',
            ]);
        }

        $username = strtolower(trim($validated['username']));
        if (AppUser::whereRaw('LOWER(username) = ?', [$username])->exists()) {
            return $this->liveErrorResponse($request, 'اسم المستخدم هذا محجوز مسبقاً.', [
                'username' => 'اسم المستخدم هذا محجوز مسبقاً.',
            ]);
        }

        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, $isUnitManager, $scopeErrors] = $this->resolveValidatedUserScope(
            $request,
            $validated,
            $roleIds,
            $hasSuperRole,
            null
        );
        if ($scopeErrors !== null) {
            $firstErr = is_array($scopeErrors) ? (string) reset($scopeErrors) : 'بيانات النطاق غير صالحة.';

            return $this->liveErrorResponse($request, $firstErr, $scopeErrors);
        }

        $isActive = $request->boolean('is_active', true);

        $selfRoleModel = $hasSelfRole && ! $hasSuperRole ? AppRole::where('role_code', 'EMPLOYEE_SELF')->first() : null;
        $directPermissionIds = $hasSuperRole
            ? ($validated['direct_permission_ids'] ?? [])
            : $this->policy->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], $selfRoleModel, null, true);
        $directPermissionIds = $this->policy->filterMasterDataPermissionsForScope($directPermissionIds, $scopeLevel, $hasSuperRole);

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageTargetScope(
                $actingUser,
                $scopeLevel,
                $scopeUnitId,
                $allowedStaffTypes,
                $dataDomain,
                $validated['employee_id'] ?? null
            );
            $this->policy->assertActorCanAssignRoles($actingUser, $roleIds);
            $this->policy->assertActorCanGrantPermissions($actingUser, $directPermissionIds);
        }

        DB::beginTransaction();
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['app_users_username_'.$username]);
            }

            if (AppUser::whereRaw('LOWER(username) = ?', [$username])->exists()) {
                DB::rollBack();

                return $this->liveErrorResponse($request, 'اسم المستخدم هذا محجوز مسبقاً.', [
                    'username' => 'اسم المستخدم هذا محجوز مسبقاً.',
                ]);
            }

            $user = AppUser::create([
                'username' => $username,
                'password_hash' => Hash::make($validated['password']),
                'password_changed_at' => now(),
                'force_password_change' => $request->boolean('force_password_change'),
                'session_timeout_minutes' => $validated['session_timeout_minutes'] ?? null,
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'is_unit_manager' => $isUnitManager,
                'data_domain' => $dataDomain,
                'allowed_staff_types' => $allowedStaffTypes,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
            ]);

            $user->roles()->sync($roleIds);
            $user->directPermissions()->sync($directPermissionIds);

            AuditLogService::log('CREATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'is_unit_manager' => $isUnitManager,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
                'direct_permissions' => $directPermissionIds,
            ]);

            DB::commit();

            RealtimeDispatcher::dispatch(new UserDirectoryChanged(
                'created',
                (string) $user->user_id,
                null,
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse($request, "تم إنشاء حساب المستخدم [{$user->username}] بنجاح وتطبيق صلاحيات الدور المحدد.", [
                'user_id' => (string) $user->user_id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create app user', ['exception' => $e->getMessage()]);
            if (str_contains($e->getMessage(), 'uq_active_unit_manager')) {
                return $this->liveErrorResponse($request, 'لا يمكن تعيين أكثر من مدير وحدة نشط واحد لنفس الوحدة التنظيمية.', [
                    'scope_unit_id' => 'لا يمكن تعيين أكثر من مدير وحدة نشط واحد لنفس الوحدة التنظيمية.',
                ]);
            }

            return $this->liveErrorResponse($request, 'تعذر إنشاء الحساب بسبب تعارض أو خطأ غير متوقع، يرجى مراجعة البيانات.');
        }
    }

    public function update(Request $request, $id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل حسابات مدير النظام (SUPER_ADMIN) محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        if ($request->filled('username')) {
            $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        }

        $preRoleIds = $request->filled('role_id')
            ? [$request->input('role_id')]
            : (array) $request->input('role_ids', []);
        if ($request->input('scope_level') === 'system' && $this->policy->hasSuperAdminRoleId($preRoleIds)) {
            $request->merge(['scope_level' => 'university']);
        }

        $allowedScopeKeys = $this->policy->allowedScopeKeys($user->scope_level === 'system' ? null : $user->scope_level);

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', "unique:app_users,username,{$user->user_id},user_id"],
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'role_id' => 'nullable|exists:app_roles,role_id',
            'role_ids' => 'required_without:role_id|array|min:1',
            'role_ids.*' => 'exists:app_roles,role_id',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'is_unit_manager' => 'nullable|boolean',
            'data_domain' => 'nullable|in:all,self,academic,administrative,contractor,academic_and_contractor,dispatched,legal',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
            'employee_id' => "nullable|exists:employees,employee_id|unique:app_users,employee_id,{$user->user_id},user_id",
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
            'session_timeout_minutes' => 'nullable|integer|min:1|max:1440',
        ], [
            'username.regex' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام ونقاط أو شرطات فقط بدون مسافات أو علامات خاصة.',
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->policy->hasSuperAdminRoleId($roleIds);
        $hasReservedAdminRole = $this->policy->hasReservedAdminRoleId($roleIds);
        $hasSelfRole = $this->policy->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');
        $isActive = $request->boolean('is_active', true);

        if ($user->isSystemOwner() && (! $hasSuperRole || ! $isActive)) {
            return $this->liveErrorResponse($request, 'لا يمكن إزالة دور SUPER_ADMIN أو تعطيل حساب مسؤول النظام الحساس قبل نقل الامتياز إلى حساب آخر.', [
                'role_ids' => 'لا يمكن إزالة دور SUPER_ADMIN أو تعطيل حساب مسؤول النظام الحساس قبل نقل الامتياز إلى حساب آخر.',
            ]);
        }

        if ($hasSuperRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'منح دور مدير النظام (SUPER_ADMIN) محصور بمدير النظام فقط.');
        }

        if ($hasReservedAdminRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'منح الأدوار الإدارية العليا محصور بمدير النظام فقط.');
        }

        $newUsername = strtolower(trim($validated['username']));
        $isCoreAdmin = strtolower((string) $user->getOriginal('username', $user->username)) === 'admin';

        if ($isCoreAdmin) {
            if (strtolower($newUsername) !== 'admin') {
                return $this->liveErrorResponse($request, 'لا يمكن تغيير اسم المستخدم لحساب المدير العام الأساسي (admin).', [
                    'username' => 'لا يمكن تغيير اسم المستخدم لحساب المدير العام الأساسي (admin).',
                ]);
            }
            if (! $isActive) {
                return $this->liveErrorResponse($request, 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
            }
            if (! $hasSuperRole) {
                return $this->liveErrorResponse($request, 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) عن الحساب الرئيسي admin.', [
                    'role_ids' => 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) عن الحساب الرئيسي admin.',
                ]);
            }
        }

        if (AppUser::where('user_id', '!=', $user->user_id)->whereRaw('LOWER(username) = LOWER(?)', [$newUsername])->exists()) {
            return $this->liveErrorResponse($request, 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.', [
                'username' => 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.',
            ]);
        }

        if ($user->user_id === Session::get('logged_user_id') && ! $isActive) {
            return $this->liveErrorResponse($request, 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        if ($hasSuperRole && $hasSelfRole) {
            return $this->liveErrorResponse($request, 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.', [
                'role_ids' => 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.',
            ]);
        }

        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, $isUnitManager, $scopeErrors] = $this->resolveValidatedUserScope(
            $request,
            $validated,
            $roleIds,
            $hasSuperRole,
            $user
        );
        if ($scopeErrors !== null) {
            $firstErr = is_array($scopeErrors) ? (string) reset($scopeErrors) : 'بيانات النطاق غير صالحة.';

            return $this->liveErrorResponse($request, $firstErr, $scopeErrors);
        }

        $isActive = $request->boolean('is_active', true);

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageTargetScope(
                $actingUser,
                $scopeLevel,
                $scopeUnitId,
                $allowedStaffTypes,
                $dataDomain,
                $validated['employee_id'] ?? null
            );
            $this->policy->assertActorCanAssignRoles($actingUser, $roleIds);
            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $candidateDirectIds = $this->policy->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], null, $user, true);
                $this->policy->assertActorCanGrantPermissions($actingUser, $candidateDirectIds);
            }
        }

        DB::beginTransaction();
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['app_users_username_'.$newUsername]);
            }

            if (AppUser::where('user_id', '!=', $user->user_id)->whereRaw('LOWER(username) = ?', [$newUsername])->exists()) {
                DB::rollBack();

                return $this->liveErrorResponse($request, 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.', [
                    'username' => 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.',
                ]);
            }

            $oldRoleIds = $user->roles()->pluck('app_roles.role_id')->sort()->values()->all();
            $newRoleIdsSorted = collect($roleIds)->sort()->values()->all();
            $oldStaffTypesSorted = collect($user->effectiveStaffTypes())->sort()->values()->all();
            $newStaffTypesSorted = collect($allowedStaffTypes)->sort()->values()->all();
            $oldDirectIdsSorted = $user->directPermissions()->pluck('app_permissions.permission_id')->sort()->values()->all();
            $passwordChanged = $request->filled('password');
            $securityChanged = $passwordChanged
                || ! $isActive
                || $oldRoleIds !== $newRoleIdsSorted
                || (string) $user->scope_level !== (string) $scopeLevel
                || (string) $user->scope_unit_id !== (string) $scopeUnitId
                || (bool) $user->is_unit_manager !== (bool) $isUnitManager
                || (string) ($user->data_domain ?? 'all') !== (string) $dataDomain
                || $oldStaffTypesSorted !== $newStaffTypesSorted;

            $data = [
                'username' => $newUsername,
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'is_unit_manager' => $isUnitManager,
                'data_domain' => $dataDomain,
                'allowed_staff_types' => $allowedStaffTypes,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
                'force_password_change' => $request->boolean('force_password_change'),
                'session_timeout_minutes' => $validated['session_timeout_minutes'] ?? null,
            ];

            if ($passwordChanged) {
                $data['password_hash'] = Hash::make($validated['password']);
                $data['password_changed_at'] = now();
            }

            if ($securityChanged) {
                $nowMs = (int) round(microtime(true) * 1000);
                Cache::put("user_session_invalid_before:{$user->user_id}", $nowMs, now()->addDays(30));

                $newSessionToken = bin2hex(random_bytes(32));
                $data['active_session_id'] = hash('sha256', $newSessionToken);
                if ((string) $user->user_id === (string) Session::get('logged_user_id') && $isActive) {
                    Session::put('logged_session_token', $newSessionToken);
                    Session::put('logged_session_issued_at', $nowMs + 1);
                }
            }

            $user->update($data);
            $user->roles()->sync($roleIds);
            $freshUser = $user->fresh('roles');

            $directPermissionsChanged = false;
            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $directPermissionIds = $hasSuperRole
                    ? ($validated['direct_permission_ids'] ?? [])
                    : $this->policy->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], null, $freshUser, true);
                $directPermissionIds = $this->policy->filterMasterDataPermissionsForScope($directPermissionIds, $scopeLevel, $hasSuperRole);
                $user->directPermissions()->sync($directPermissionIds);
                $directPermissionsChanged = collect($directPermissionIds)->sort()->values()->all() !== $oldDirectIdsSorted;
            } elseif (! $hasSuperRole) {
                $existingDirectIds = $user->directPermissions()->pluck('app_permissions.permission_id')->all();
                if (! empty($existingDirectIds)) {
                    $cleanedIds = $this->policy->filterOutSystemOnlyPermissions($existingDirectIds, null, $freshUser, true);
                    if (count($cleanedIds) !== count($existingDirectIds)) {
                        $user->directPermissions()->sync($cleanedIds);
                        $directPermissionsChanged = true;
                    }
                }
            }

            if ($directPermissionsChanged && ! $securityChanged) {
                $newSessionToken = bin2hex(random_bytes(32));
                $user->forceFill(['active_session_id' => hash('sha256', $newSessionToken)])->save();
                if ((string) $user->user_id === (string) Session::get('logged_user_id') && $isActive) {
                    Session::put('logged_session_token', $newSessionToken);
                }
                $securityChanged = true;
            }

            AuditLogService::log('UPDATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'is_unit_manager' => $isUnitManager,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
            ]);

            DB::commit();
            AppUser::forgetAuthCache((string) $user->user_id);

            RealtimeDispatcher::dispatch(new UserDirectoryChanged(
                'updated',
                (string) $user->user_id,
                null,
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse($request, "تم تحديث حساب المستخدم [{$user->username}] بنجاح.", [
                'user_id' => (string) $user->user_id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update app user', ['user_id' => $user->user_id, 'exception' => $e->getMessage()]);
            if (str_contains($e->getMessage(), 'uq_active_unit_manager')) {
                return $this->liveErrorResponse($request, 'لا يمكن تعيين أكثر من مدير وحدة نشط واحد لنفس الوحدة التنظيمية.', [
                    'scope_unit_id' => 'لا يمكن تعيين أكثر من مدير وحدة نشط واحد لنفس الوحدة التنظيمية.',
                ]);
            }

            return $this->liveErrorResponse($request, 'تعذر تعديل الحساب بسبب تعارض في البيانات أو خطأ غير متوقع.');
        }
    }

    /**
     * تحديث الصلاحيات الاستثنائية الممنوحة مباشرة للمستخدم (صلاحية_استثنائية — منح إضافي فقط).
     */
    public function updateDirectPermissions(Request $request, $id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل صلاحيات مدير النظام محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        $allowedScopeKeys = $this->policy->allowedScopeKeys($user->scope_level === 'system' ? null : $user->scope_level);
        if ($request->input('scope_level') === 'system' && $user->hasRole('SUPER_ADMIN')) {
            $request->merge(['scope_level' => 'university']);
        }

        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:app_permissions,permission_id',
            'deny_permissions' => 'nullable|array',
            'deny_permissions.*' => 'exists:app_permissions,permission_id',
            'permission_expires' => 'nullable|array',
            'permission_expires.*' => 'nullable|date',
            'default_expires_at' => 'nullable|date',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'is_unit_manager' => 'nullable|boolean',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative',
        ]);

        if ($request->boolean('scope_configured')) {
            $newScope = $validated['scope_level'] ?? $user->scope_level;
            if ($newScope === 'system') {
                if (! $user->hasRole('SUPER_ADMIN')) {
                    return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
                }
                $newScope = 'university';
            }
            if ((strtolower((string) $user->username) === 'admin' || $user->hasRole('SUPER_ADMIN')) && $newScope !== 'university') {
                return $this->liveErrorResponse($request, 'لا يمكن خفض النطاق الإداري لحساب مدير النظام عن مستوى الجامعة ككل.');
            }
            $newUnit = $validated['scope_unit_id'] ?? $user->scope_unit_id;
            if ($newScope === 'university' && empty($newUnit)) {
                $newUnit = OrganizationalUnit::rootUnitId();
            }
            if ($newScope !== 'self' && ! empty($newUnit)) {
                $unitObj = OrganizationalUnit::find($newUnit);
                if ($unitObj) {
                    $newScope = $unitObj->effectiveScopeLevel();
                }
            }

            $newIsUnitManager = $this->resolveUnitManagerFlag($request, $user, $newScope, $newUnit);
            if ($unitError = $this->policy->validateUnitScopeAndSingleManager($newScope, $newUnit, $newIsUnitManager, (bool) $user->is_active, (string) $user->user_id, $user->scope_unit_id)) {
                return $this->liveErrorResponse($request, $unitError);
            }

            $existingStaffTypes = $user->effectiveStaffTypes();
            $requestedStaffTypes = $request->has('allowed_staff_types')
                ? ($validated['allowed_staff_types'] ?? [])
                : ($existingStaffTypes !== [] ? $existingStaffTypes : ['all']);
            if ($newScope !== 'self' && empty($requestedStaffTypes)) {
                $requestedStaffTypes = $existingStaffTypes !== [] ? $existingStaffTypes : ['all'];
            }

            $staffTypes = $newScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($requestedStaffTypes);
            $newDomain = $this->policy->deriveLegacyDomain($newScope, $staffTypes);

            if (! $actingUser->isSuperAdmin()) {
                $this->policy->assertActorCanManageTargetScope(
                    $actingUser,
                    $newScope,
                    $newUnit,
                    $staffTypes,
                    $newDomain,
                    $user->employee_id
                );
            }

            $user->update([
                'scope_level' => $newScope,
                'scope_unit_id' => $newUnit,
                'is_unit_manager' => $newIsUnitManager,
                'allowed_staff_types' => $staffTypes,
                'data_domain' => $newDomain,
            ]);
        }

        $permissionIds = $this->policy->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], null, $user, false);
        $effectiveScope = $user->resolveAnchoredScopeLevel();
        $permissionIds = $this->policy->filterMasterDataPermissionsForScope($permissionIds, $effectiveScope, $user->isSuperAdmin());
        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        $denyPermissionIds = array_values(array_unique(array_filter((array) ($validated['deny_permissions'] ?? []))));
        if ($user->isSystemOwner()) {
            $denyPermissionIds = [];
        }

        $expiresMap = (array) ($validated['permission_expires'] ?? []);
        $defaultExpires = ! empty($validated['default_expires_at'])
            ? Carbon::parse((string) $validated['default_expires_at'])->endOfDay()
            : null;

        $resolveExpiry = static function ($permId) use ($expiresMap, $defaultExpires): ?Carbon {
            $raw = $expiresMap[$permId] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                return Carbon::parse(trim($raw))->endOfDay();
            }

            return $defaultExpires;
        };

        $syncPayload = [];
        foreach ($permissionIds as $pid) {
            $syncPayload[$pid] = [
                'effect' => 'allow',
                'expires_at' => $resolveExpiry($pid),
            ];
        }
        foreach ($denyPermissionIds as $pid) {
            $syncPayload[$pid] = [
                'effect' => 'deny',
                'expires_at' => $resolveExpiry($pid),
            ];
        }

        $user->directPermissions()->sync($syncPayload);
        AppUser::forgetAuthCache((string) $user->user_id);
        $this->policy->rotateSecurityTokensForUser($user);
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_USER_DIRECT_PERMISSIONS', 'user_permissions', $user->user_id, null, [
            'username' => $user->username,
            'direct_allow_count' => count($permissionIds),
            'direct_deny_count' => count($denyPermissionIds),
        ]);

        RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
            (string) $user->user_id,
            'permissions_updated',
            'تم تحديث صلاحيات أو نطاق حسابك من قبل مدير النظام.'
        ));

        RealtimeDispatcher::dispatch(new UserDirectoryChanged(
            'permissions_updated',
            (string) $user->user_id,
            null,
            $actingUser?->user_id ? (string) $actingUser->user_id : null
        ));

        $successMessage = "تم تحديث الصلاحيات الاستثنائية للمستخدم [{$user->username}] بنجاح.";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $successMessage,
                'user_id' => (string) $user->user_id,
            ]);
        }

        if ($request->input('redirect_tab') === 'matrix') {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $user->user_id])
                ->with('success', $successMessage);
        }

        return back()->with('success', $successMessage);
    }

    public function toggleStatus($id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if ($user->isSystemOwner()) {
            abort(403, 'انقل امتياز مسؤول النظام الحساس قبل تغيير حالة حسابه.');
        }

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل حالة حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        if (strtolower((string) $user->username) === 'admin') {
            return $this->liveErrorResponse(request(), 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return $this->liveErrorResponse(request(), 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        $targetActive = ! $user->is_active;
        if ($targetActive && $user->is_unit_manager && $user->scope_unit_id) {
            if ($unitError = $this->policy->validateUnitScopeAndSingleManager($user->scope_level, $user->scope_unit_id, true, true, (string) $user->user_id, $user->scope_unit_id)) {
                return $this->liveErrorResponse(request(), $unitError);
            }
        }

        $user->is_active = $targetActive;
        if (! $user->is_active) {
            $user->active_session_id = hash('sha256', bin2hex(random_bytes(32)));
        }
        $user->save();
        AppUser::forgetAuthCache((string) $user->user_id);

        AuditLogService::log('TOGGLE_USER_STATUS', 'app_users', $user->user_id, null, ['is_active' => $user->is_active]);

        if (! $user->is_active) {
            RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                (string) $user->user_id,
                'account_disabled',
                'تم تعطيل هذا الحساب من قبل مدير النظام.'
            ));
        }

        RealtimeDispatcher::dispatch(new UserDirectoryChanged(
            'status_toggled',
            (string) $user->user_id,
            null,
            $actingUser?->user_id ? (string) $actingUser->user_id : null
        ));

        $statusText = $user->is_active ? 'تفعيل' : 'تعطيل';

        return $this->liveSuccessResponse(request(), "تم {$statusText} حساب المستخدم [{$user->username}] بنجاح.", [
            'user_id' => (string) $user->user_id,
            'is_active' => (bool) $user->is_active,
        ]);
    }

    public function unlockAccount(string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        AuditLogService::log('UNLOCK_APP_USER', 'app_users', $user->user_id, null, [
            'username' => $user->username,
        ]);

        RealtimeDispatcher::dispatch(new UserDirectoryChanged('unlocked', (string) $user->user_id));

        return $this->liveSuccessResponse(request(), "تم فك قفل حساب المستخدم [{$user->username}] وتصفير محاولات الدخول الفاشلة.", [
            'user_id' => (string) $user->user_id,
            'is_locked' => false,
        ]);
    }

    public function lockAccount(Request $request, string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        if ($user->isSystemOwner()) {
            abort(403, 'لا يمكن قفل حساب مسؤول النظام الحساس.');
        }

        $minutes = max(5, min(1440, (int) $request->input('minutes', 30)));
        $lockedUntil = now()->addMinutes($minutes);

        $user->forceFill([
            'locked_until' => $lockedUntil,
            'active_session_id' => null,
        ])->save();

        Cache::put("user_session_invalid_before:{$user->user_id}", (int) round(microtime(true) * 1000), now()->addDays(30));

        AuditLogService::log('LOCK_APP_USER', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'locked_until' => $lockedUntil->toIso8601String(),
        ]);

        RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
            (string) $user->user_id,
            'account_locked',
            "تم قفل حسابك مؤقتاً لمدة {$minutes} دقيقة من قبل مدير النظام."
        ));

        RealtimeDispatcher::dispatch(new UserDirectoryChanged('locked', (string) $user->user_id));

        return $this->liveSuccessResponse($request, "تم قفل حساب المستخدم [{$user->username}] لمدة {$minutes} دقيقة.", [
            'user_id' => (string) $user->user_id,
            'is_locked' => true,
        ]);
    }

    public function forcePasswordReset(string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        $user->forceFill(['force_password_change' => true])->save();

        AuditLogService::log('FORCE_PASSWORD_CHANGE', 'app_users', $user->user_id, null, [
            'username' => $user->username,
        ]);

        RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
            (string) $user->user_id,
            'force_password_change',
            'مطلوب تغيير كلمة المرور الحالية قبل متابعة استخدام النظام.'
        ));

        RealtimeDispatcher::dispatch(new UserDirectoryChanged('force_password_change', (string) $user->user_id));

        return $this->liveSuccessResponse(request(), "سيتم إلزام المستخدم [{$user->username}] بتغيير كلمة المرور عند الدخول التالي.", [
            'user_id' => (string) $user->user_id,
        ]);
    }

    public function resetTwoFactor(string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_secret' => null,
        ])->save();

        AuditLogService::log('RESET_TWO_FACTOR', 'app_users', $user->user_id, null, [
            'username' => $user->username,
        ]);

        RealtimeDispatcher::dispatch(new UserDirectoryChanged('reset_2fa', (string) $user->user_id));

        return $this->liveSuccessResponse(request(), "تمت إعادة تعيين المصادقة الثنائية للمستخدم [{$user->username}].", [
            'user_id' => (string) $user->user_id,
        ]);
    }

    private function resolveManageableTargetUser(string $id): AppUser
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'إدارة حسابات مدير النظام محصورة بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        return $user;
    }

    public function destroy($id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if ($user->isSystemOwner()) {
            abort(403, 'انقل امتياز مسؤول النظام الحساس قبل حذف حسابه.');
        }

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'حذف حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        if (strtolower((string) $user->username) === 'admin') {
            return $this->liveErrorResponse(request(), 'لا يمكن حذف حساب المدير العام الأساسي للنظام.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return $this->liveErrorResponse(request(), 'لا يمكنك حذف حسابك الحالي أثناء تسجيل الدخول به.');
        }

        if (
            ChangeRequest::where('requested_by_user_id', $id)->exists()
            || ChangeRequestApproval::where('approver_user_id', $id)->exists()
        ) {
            return $this->liveErrorResponse(request(), 'لا يمكن حذف هذا المستخدم لارتباطه بطلبات تعديل أو موافقات مسجلة في سجل سير العمل؛ يمكنك تعطيل الحساب بدلاً من الحذف.');
        }

        DB::beginTransaction();
        try {
            $username = $user->username;
            $user->roles()->detach();
            $user->directPermissions()->detach();
            $user->delete();

            AuditLogService::log('DELETE_APP_USER', 'app_users', $id, null, ['deleted_username' => $username]);

            DB::commit();

            RealtimeDispatcher::dispatch(new UserDirectoryChanged(
                'deleted',
                (string) $id,
                null,
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse(request(), "تم حذف حساب المستخدم [{$username}] بنجاح.", [
                'user_id' => (string) $id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete app user', ['user_id' => $id, 'exception' => $e->getMessage()]);

            return $this->liveErrorResponse(request(), 'تعذر حذف الحساب لارتباطه بسجلات نظامية أخرى.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function liveSuccessResponse(Request $request, string $message, array $payload = []): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'ok' => true,
                'message' => $message,
            ], $payload));
        }

        return back()->with('success', $message);
    }

    /**
     * @param  array<string, string|list<string>>|null  $errors
     */
    private function liveErrorResponse(Request $request, string $message, ?array $errors = null, int $status = 422): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_filter([
                'ok' => false,
                'message' => $message,
                'errors' => $errors,
            ], static fn ($v) => $v !== null), $status);
        }

        $redirect = back()->withInput($request->except(['password']));

        return $errors !== null
            ? $redirect->withErrors($errors)
            : $redirect->with('error', $message);
    }

    /**
     * توحيد تحليل والتحقق من النطاق الجغرافي المرتبط بالوحدة التنظيمية وصلاحية المدير الوحيد.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: list<string>, 4: bool, 5: ?array<string, string>}
     */
    private function resolveValidatedUserScope(
        Request $request,
        array $validated,
        array $roleIds,
        bool $hasSuperRole,
        ?AppUser $existingUser = null
    ): array {
        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes] = $this->policy->resolveRoleScopeAndDomain(
            $roleIds,
            $validated['scope_level'] ?? null,
            $validated['data_domain'] ?? null,
            $validated['scope_unit_id'] ?? null,
            $request->has('allowed_staff_types') ? ($validated['allowed_staff_types'] ?? []) : null,
            $request->boolean('role_driven')
        );

        $isActive = $request->boolean('is_active', true);
        $isUnitScoped = in_array($scopeLevel, StaffConstants::UNIT_SCOPED_LEVELS, true);
        $isUnitManager = $isUnitScoped && $request->boolean('is_unit_manager', false);

        if ($isUnitScoped && empty($scopeUnitId)) {
            return [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, false, [
                'scope_unit_id' => 'يجب تحديد الوحدة التنظيمية المرتبطة بهذا النطاق المكاني.',
            ]];
        }

        if ($hasSuperRole) {
            if ($scopeLevel !== 'university' || ($scopeUnitId && ! OrganizationalUnit::find($scopeUnitId)?->isRootUniversity())) {
                return [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, false, [
                    'scope_level' => 'دور مدير النظام (SUPER_ADMIN) يرتبط حصراً بوحدة الجامعة الأم (الجامعة ككل).',
                ]];
            }
            $scopeLevel = 'university';
            $dataDomain = 'all';
            $scopeUnitId = $scopeUnitId ?: OrganizationalUnit::rootUnitId();
            $allowedStaffTypes = ['all'];
            $isUnitManager = false;
        } elseif ($scopeLevel === 'system') {
            return [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, false, [
                'scope_level' => 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.',
            ]];
        }

        if ($unitError = $this->policy->validateUnitScopeAndSingleManager(
            $scopeLevel,
            $scopeUnitId,
            $isUnitManager,
            $isActive,
            $existingUser ? (string) $existingUser->user_id : null,
            $existingUser?->scope_unit_id
        )) {
            return [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, $isUnitManager, [
                'scope_unit_id' => $unitError,
            ]];
        }

        return [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes, $isUnitManager, null];
    }

    private function resolveUnitManagerFlag(Request $request, AppUser $user, string $scopeLevel, ?string $scopeUnitId): bool
    {
        if (! in_array($scopeLevel, StaffConstants::UNIT_SCOPED_LEVELS, true)) {
            return false;
        }
        if ($request->has('is_unit_manager')) {
            return $request->boolean('is_unit_manager');
        }
        if ((string) $scopeUnitId !== (string) $user->scope_unit_id) {
            return false;
        }

        return (bool) $user->is_unit_manager;
    }
}
