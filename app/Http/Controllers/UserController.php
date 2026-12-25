<?php

namespace App\Http\Controllers;

use App\Events\Realtime\SidebarTabUpdated;
use App\Events\Realtime\UserSecurityStateChanged;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Scopes\ActiveOnlyScope;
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
            $isInactiveView = $request->input('status') === 'inactive';
            if ($isInactiveView && ! $actingUser?->isSuperAdmin()) {
                abort(403, 'عرض الحسابات المعطلة محصور بمدير النظام.');
            }

            $query = AppUser::query();
            if ($isInactiveView) {
                $query->withoutGlobalScope(ActiveOnlyScope::class);
            }
            $query->with(['roles', 'directPermissions', 'scopeUnit', 'employee']);

            if ($actingUser && ! $actingUser->isSuperAdmin()) {
                $reservedCodes = array_merge(['SUPER_ADMIN'], AppUser::UNIVERSITY_ADMIN_ROLES);
                $hiddenScopes = $actingUser->isUniversityScoped() ? ['system'] : ['system', 'university'];
                $query->whereNotIn('scope_level', $hiddenScopes)
                    ->whereDoesntHave('roles', fn ($rq) => $rq->whereIn('role_code', $reservedCodes));

                $allowedUnits = $actingUser->accessibleUnitIds();
                if ($allowedUnits !== null) {
                    $query->where(function ($uq) use ($allowedUnits) {
                        $uq->whereIn('scope_unit_id', $allowedUnits)
                            ->orWhereExists(function ($assignmentQuery) use ($allowedUnits): void {
                                $assignmentQuery->selectRaw('1')
                                    ->from('employee_organizational_units as user_employee_units')
                                    ->whereColumn('user_employee_units.employee_id', 'app_users.employee_id')
                                    ->whereIn('user_employee_units.organizational_unit_id', $allowedUnits);
                            });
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

            $pagedUsers = BrowseLimitService::paginate($query->orderBy('username'), $request, BrowseLimitService::DEFAULT_PER_PAGE);
            $users = $pagedUsers['paginator'];
            $usersActualTotal = $pagedUsers['actualTotal'];
            $usersCapReached = $pagedUsers['capReached'];
        }

        $isInactiveRoleView = $activeTab === 'matrix'
            && $matrixMode === 'roles'
            && $request->input('status') === 'inactive';
        if ($isInactiveRoleView && ! $actingUser?->isSuperAdmin()) {
            abort(403, 'عرض الأدوار المعطلة محصور بمدير النظام.');
        }

        $rolesQuery = AppRole::query();
        if ($isInactiveRoleView) {
            $rolesQuery->withoutGlobalScope(ActiveOnlyScope::class)->where('is_active', false);
        }
        $rolesQuery->orderBy('role_name');
        if ($activeTab === 'matrix') {
            $rolesQuery->with('permissions')->withCount('users');
        }
        $roles = $rolesQuery->get();
        $permissions = $activeTab === 'matrix'
            ? AppPermission::orderBy('permission_code')->orderBy('screen_name')->orderBy('operation_name')->get()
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
                ->when(
                    $actingUser && ! $actingUser->isSuperAdmin() && $actingUser->accessibleUnitIds() !== null,
                    fn ($q) => $q->whereIn('organizational_unit_id', $actingUser->accessibleUnitIds())
                )
                ->with(['unitType:unit_type_id,type_name_ar,scope_level'])
                ->orderByRaw('CASE WHEN parent_unit_id IS NULL THEN 0 ELSE 1 END ASC')
                ->orderBy('unit_name_ar')
                ->get()
            : collect();

        $rootUnitId = OrganizationalUnit::rootUnitId();
        $assignableScopeLevels = StaffConstants::assignableScopeLevels(false);
        $allScopeLevels = $assignableScopeLevels;

        $stats = ['total_users' => 0, 'active_users' => 0, 'system_admins' => 0, 'total_roles' => 0];
        if ($activeTab === 'users') {
            $totalUsersCount = AppUser::withoutGlobalScope(ActiveOnlyScope::class)->count();
            $activeUsersCount = AppUser::where('app_users.is_active', true)->count();
            $stats = [
                'total_users' => $totalUsersCount,
                'active_users' => $activeUsersCount,
                'system_admins' => AppUser::whereHas('roles', fn ($rq) => $rq->where('role_code', 'SUPER_ADMIN'))->count(),
                'total_roles' => AppRole::count(),
            ];
        }

        if ($activeTab === 'users'
            && $users
            && $request->header('X-Pjax-Partial') !== '1'
            && ($request->ajax() || $request->get('ajax') == '1')
            && $request->integer('page', 1) > 1) {
            $isEmptyAppendPage = $users->isEmpty();
            $html = $isEmptyAppendPage ? '' : view('users.partials._rows', compact('users'))->render();
            $mobileHtml = $isEmptyAppendPage ? '' : view('users.partials._mobile_cards', compact('users'))->render();

            return response()->json(array_merge([
                'html' => $html,
                'mobile_html' => $mobileHtml,
                'total' => (int) $users->total(),
            ], BrowseLimitService::jsonPaginationMeta($pagedUsers)));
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
                'userAccount' => fn ($uq) => $uq->withoutGlobalScope(ActiveOnlyScope::class)
                    ->select(['user_id', 'employee_id', 'username', 'is_active']),
            ])
            ->enabled()
            ->visibleTo($currentUser)
            ->search($q, false)
            ->orderBy('full_name_ar')
            ->limit(20)
            ->get(['employee_id', 'full_name_ar', 'employee_number']);

        $hasValidExcludeUserId = $excludeUserId !== '' && Str::isUuid($excludeUserId);

        return response()->json($employees->map(function (Employee $emp) use ($excludeUserId, $hasValidExcludeUserId) {
            $unit = $emp->current_unit;
            $eligibleUnit = $this->policy->resolveNearestScopeEligibleUnit($unit);
            $linkedUser = $emp->userAccount;
            $isLinkedToOther = $linkedUser !== null
                && ! ($hasValidExcludeUserId && (string) $linkedUser->user_id === $excludeUserId);

            return [
                'employee_id' => $emp->employee_id,
                'full_name_ar' => $emp->full_name_ar,
                'employee_number' => $emp->employee_number,
                'unit_id' => $unit?->organizational_unit_id,
                'unit_name' => $unit?->unit_name_ar,
                'scope_eligible_unit_id' => $eligibleUnit?->organizational_unit_id,
                'scope_eligible_unit_name' => $eligibleUnit?->unit_name_ar,
                'is_linked' => $isLinkedToOther,
                'linked_username' => $isLinkedToOther ? $linkedUser->username : null,
                'linked_user_is_active' => $isLinkedToOther ? (bool) $linkedUser->is_active : null,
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

        $allowedScopeKeys = array_values(array_unique(array_merge(
            array_keys(StaffConstants::assignableScopeLevels(false)),
            ['unit', 'self']
        )));

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:app_users,username'],
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'role_id' => 'nullable|exists:app_roles,role_id',
            'role_ids' => 'required_without:role_id|array|min:1',
            'role_ids.*' => 'exists:app_roles,role_id',
            'scope_mode_ui' => 'nullable|in:self,unit',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,academic,administrative,self',
            'employee_id' => 'nullable|exists:employees,employee_id|unique:app_users,employee_id',
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
        ], [
            'username.regex' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام ونقاط أو شرطات فقط بدون مسافات أو علامات خاصة.',
            'employee_id.unique' => 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.',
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

        if ($hasSuperRole && ! $actingUser->isPrimarySystemOwner()) {
            abort(403, 'ترقية أو إنشاء حساب بدور مدير النظام (SUPER_ADMIN) محصورة بحساب مالك النظام الرئيسي (admin) فقط.');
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
        if (AppUser::withoutGlobalScope(ActiveOnlyScope::class)->whereRaw('LOWER(username) = ?', [$username])->exists()) {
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

            if (AppUser::withoutGlobalScope(ActiveOnlyScope::class)->whereRaw('LOWER(username) = ?', [$username])->exists()) {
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
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
            ]);

            $user->roles()->sync($roleIds);
            $user->directPermissions()->sync($directPermissionIds);

            AuditLogService::log('CREATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
                'direct_permissions' => $directPermissionIds,
            ]);

            if ($hasSuperRole) {
                AuditLogService::log('PROMOTE_SUPER_ADMIN', 'app_users', $user->user_id, null, [
                    'username' => $user->username,
                    'source' => 'create',
                ]);
            }

            DB::commit();

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'users',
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
            if (str_contains($e->getMessage(), 'app_users_employee_id') || str_contains($e->getMessage(), 'app_users.employee_id')) {
                return $this->liveErrorResponse($request, 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.', [
                    'employee_id' => 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.',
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
            'scope_mode_ui' => 'nullable|in:self,unit',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,academic,administrative,self',
            'employee_id' => "nullable|exists:employees,employee_id|unique:app_users,employee_id,{$user->user_id},user_id",
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
            'force_password_change' => 'nullable|boolean',
        ], [
            'username.regex' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام ونقاط أو شرطات فقط بدون مسافات أو علامات خاصة.',
            'employee_id.unique' => 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.',
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->policy->hasSuperAdminRoleId($roleIds);
        $hasReservedAdminRole = $this->policy->hasReservedAdminRoleId($roleIds);
        $hasSelfRole = $this->policy->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');
        $isActive = $request->boolean('is_active', true);

        $wasSuperAdmin = $user->isSuperAdmin();
        $isPrimaryTarget = $user->isPrimarySystemOwner();

        if ($hasSuperRole && ! $wasSuperAdmin && ! $actingUser->isPrimarySystemOwner()) {
            abort(403, 'ترقية الحسابات إلى دور مدير النظام (SUPER_ADMIN) محصورة بحساب مالك النظام الرئيسي (admin) فقط.');
        }

        if ($wasSuperAdmin && ! $isPrimaryTarget && ! $actingUser->isPrimarySystemOwner()) {
            abort(403, 'تعديل حسابات مدير النظام (SUPER_ADMIN) الإضافية محصور بحساب مالك النظام الرئيسي (admin) فقط.');
        }

        if ($isPrimaryTarget && ! $actingUser->isPrimarySystemOwner()) {
            abort(403, 'تعديل بيانات أو كلمة مرور حساب مالك النظام الرئيسي (admin) محصور بصاحب الحساب نفسه فقط.');
        }

        if ($isPrimaryTarget && (! $hasSuperRole || ! $isActive)) {
            return $this->liveErrorResponse($request, 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) أو تعطيل حساب مالك النظام الرئيسي (admin).', [
                'role_ids' => 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) أو تعطيل حساب مالك النظام الرئيسي (admin).',
            ]);
        }

        if ($wasSuperAdmin && ! $hasSuperRole) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'demote')) {
                return $this->liveErrorResponse($request, $superErr, [
                    'role_ids' => $superErr,
                ]);
            }
        }

        if ($wasSuperAdmin && ! $isActive) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'deactivate')) {
                return $this->liveErrorResponse($request, $superErr, [
                    'is_active' => $superErr,
                ]);
            }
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

        if (AppUser::withoutGlobalScope(ActiveOnlyScope::class)->where('user_id', '!=', $user->user_id)->whereRaw('LOWER(username) = LOWER(?)', [$newUsername])->exists()) {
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
            if ($wasSuperAdmin || $hasSuperRole) {
                $this->policy->lockSuperAdminMutations();
            }
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['app_users_username_'.$newUsername]);
            }

            if ($wasSuperAdmin && (! $hasSuperRole || ! $isActive) && $this->policy->countActiveSuperAdmins((string) $user->user_id) < 1) {
                DB::rollBack();
                $lastAdminMsg = 'لا يمكن تنفيذ هذا الإجراء لأنه سيُبقي النظام بدون أي حساب مدير نظام (SUPER_ADMIN) نشط.';

                return $this->liveErrorResponse($request, $lastAdminMsg, [
                    'role_ids' => $lastAdminMsg,
                ]);
            }

            if (AppUser::withoutGlobalScope(ActiveOnlyScope::class)->where('user_id', '!=', $user->user_id)->whereRaw('LOWER(username) = ?', [$newUsername])->exists()) {
                DB::rollBack();

                return $this->liveErrorResponse($request, 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.', [
                    'username' => 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.',
                ]);
            }

            $oldRoleIds = $user->roles()->pluck('app_roles.role_id')->sort()->values()->all();
            $newRoleIdsSorted = collect($roleIds)->sort()->values()->all();
            $oldStaffTypesSorted = collect($user->effectiveStaffTypes())->sort()->values()->all();
            $newStaffTypesSorted = collect($allowedStaffTypes)->sort()->values()->all();
            $oldDirectOverrides = $user->directPermissions()->get();
            $normalizeDirectMap = static function (array $items): array {
                $map = [];
                foreach ($items as $pid => $meta) {
                    $expires = $meta['expires_at'] ?? null;
                    $map[(string) $pid] = [
                        'effect' => strtolower((string) ($meta['effect'] ?? 'allow')),
                        'expires_at' => $expires ? Carbon::parse((string) $expires)->format('Y-m-d H:i:s') : null,
                    ];
                }
                ksort($map);

                return $map;
            };
            $oldDirectMap = $normalizeDirectMap(
                $oldDirectOverrides->mapWithKeys(fn ($ov) => [
                    (string) $ov->permission_id => [
                        'effect' => $ov->pivot?->effect ?? 'allow',
                        'expires_at' => $ov->pivot?->expires_at,
                    ],
                ])->all()
            );
            $passwordChanged = $request->filled('password');
            $deactivated = $user->is_active && ! $isActive;
            $credentialsOrStatusChanged = $passwordChanged || ! $isActive;
            $accessChanged = $oldRoleIds !== $newRoleIdsSorted
                || (string) $user->scope_level !== (string) $scopeLevel
                || (string) $user->scope_unit_id !== (string) $scopeUnitId
                || (string) ($user->data_domain ?? 'all') !== (string) $dataDomain
                || $oldStaffTypesSorted !== $newStaffTypesSorted;

            $data = [
                'username' => $newUsername,
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
                'force_password_change' => $request->has('force_password_change')
                    ? $request->boolean('force_password_change')
                    : (bool) $user->force_password_change,
            ];

            if ($passwordChanged) {
                $data['password_hash'] = Hash::make($validated['password']);
                $data['password_changed_at'] = now();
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
                $syncPayload = [];
                foreach ($directPermissionIds as $pid) {
                    $syncPayload[$pid] = ['effect' => 'allow'];
                }
                foreach ($oldDirectOverrides as $ov) {
                    $ovEffect = strtolower((string) ($ov->pivot?->effect ?? 'allow'));
                    if ($ovEffect === 'deny' || ! empty($ov->pivot?->expires_at)) {
                        if ($ovEffect === 'deny' && ! array_key_exists($ov->permission_id, $syncPayload)) {
                            $syncPayload[$ov->permission_id] = [
                                'effect' => 'deny',
                                'expires_at' => $ov->pivot?->expires_at,
                            ];
                        } elseif (array_key_exists($ov->permission_id, $syncPayload) && $ovEffect === 'allow') {
                            $syncPayload[$ov->permission_id]['expires_at'] = $ov->pivot?->expires_at;
                        }
                    }
                }
                $user->directPermissions()->sync($syncPayload);
                $directPermissionsChanged = $normalizeDirectMap($syncPayload) !== $oldDirectMap;
            } elseif (! $hasSuperRole) {
                $allowIds = $oldDirectOverrides
                    ->filter(fn ($p): bool => strtolower((string) ($p->pivot?->effect ?? 'allow')) !== 'deny')
                    ->pluck('permission_id')
                    ->all();
                if (! empty($allowIds)) {
                    $cleanedAllowIds = $this->policy->filterOutSystemOnlyPermissions($allowIds, null, $freshUser, true);
                    if (count($cleanedAllowIds) !== count($allowIds)) {
                        $removedIds = array_diff($allowIds, $cleanedAllowIds);
                        $user->directPermissions()->detach($removedIds);
                        $directPermissionsChanged = true;
                    }
                }
            }

            AuditLogService::log('UPDATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
            ]);

            if (! $wasSuperAdmin && $hasSuperRole) {
                AuditLogService::log('PROMOTE_SUPER_ADMIN', 'app_users', $user->user_id, null, [
                    'username' => $user->username,
                    'source' => 'update',
                ]);
            } elseif ($wasSuperAdmin && ! $hasSuperRole) {
                AuditLogService::log('DEMOTE_SUPER_ADMIN', 'app_users', $user->user_id, ['role_code' => 'SUPER_ADMIN'], [
                    'username' => $user->username,
                    'new_role_ids' => $roleIds,
                ]);
            }

            DB::commit();
            AppUser::forgetAuthCache((string) $user->user_id);

            if ($credentialsOrStatusChanged) {
                if (! $isActive) {
                    Cache::forget("user_active_session:{$user->user_id}");
                }
                $this->policy->invalidateUserSessions([(string) $user->user_id], 'security', $passwordChanged);
                if ($deactivated && (string) $user->user_id !== (string) Session::get('logged_user_id')) {
                    RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                        (string) $user->user_id,
                        'account_disabled',
                        'تم تعطيل هذا الحساب من قبل مدير النظام.'
                    ));
                }
            } elseif ($accessChanged || $directPermissionsChanged) {
                $this->policy->invalidateUserSessions([(string) $user->user_id], 'permissions');
            }

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'users',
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
            if (str_contains($e->getMessage(), 'app_users_employee_id') || str_contains($e->getMessage(), 'app_users.employee_id')) {
                return $this->liveErrorResponse($request, 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.', [
                    'employee_id' => 'ملف الكادر المحدد مربوط بالفعل بحساب مستخدم آخر، ولا يمكن ربط الكادر بأكثر من حساب.',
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
            'permission_expires_hours' => 'nullable|array',
            'permission_expires_hours.*' => 'nullable|integer|min:0|max:8760',
            'default_expires_at' => 'nullable|date',
            'default_expires_hours' => 'nullable|integer|min:1|max:8760',
            'scope_mode_ui' => 'nullable|in:self,unit',
            'scope_level' => ['nullable', Rule::in($allowedScopeKeys)],
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,academic,administrative,self',
        ]);

        if ($request->boolean('scope_configured')) {
            $newScope = $validated['scope_level'] ?? $user->scope_level;
            if ($newScope === 'system') {
                if (! $user->hasRole('SUPER_ADMIN')) {
                    return $this->liveErrorResponse($request, 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
                }
                $newScope = 'university';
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
            if ((strtolower((string) $user->username) === 'admin' || $user->hasRole('SUPER_ADMIN')) && $newScope !== 'university') {
                return $this->liveErrorResponse($request, 'لا يمكن خفض النطاق الإداري لحساب مدير النظام عن مستوى الجامعة ككل.');
            }

            $newIsUnitManager = false;

            $newDomain = $validated['data_domain'] ?? ($newScope === 'self' ? 'self' : ($user->data_domain ?? 'all'));
            $staffTypes = $newScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes(null, $newDomain);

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
                'data_domain' => $newDomain,
            ]);
        }

        $denyPermissionIds = array_values(array_unique(array_filter((array) ($validated['deny_permissions'] ?? []))));
        $permissionIds = $this->policy->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], null, $user, false, $denyPermissionIds);
        $effectiveScope = $user->resolveAnchoredScopeLevel();
        $permissionIds = $this->policy->filterMasterDataPermissionsForScope($permissionIds, $effectiveScope, $user->isSuperAdmin());
        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        if ($user->isSuperAdmin()) {
            if (! $actingUser->isPrimarySystemOwner()) {
                abort(403, 'تعديل استثناءات صلاحيات مدير النظام (SUPER_ADMIN) محصور بحساب مالك النظام الرئيسي (admin) فقط.');
            }
            if (! empty($denyPermissionIds)) {
                if ($denyErr = $this->policy->superAdminActionError($actingUser, $user, 'deny')) {
                    return $this->liveErrorResponse($request, $denyErr, [
                        'deny_permissions' => $denyErr,
                    ]);
                }

                $systemOnlyIds = AppPermission::where(function ($q) {
                    foreach (StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS as $idx => $prefix) {
                        if ($idx === 0) {
                            $q->where('permission_code', 'like', $prefix.'.%');
                        } else {
                            $q->orWhere('permission_code', 'like', $prefix.'.%');
                        }
                    }
                })->pluck('permission_id')->all();

                $blockedGovernanceDeny = array_values(array_intersect($denyPermissionIds, $systemOnlyIds));
                if (! empty($blockedGovernanceDeny)) {
                    $govMsg = 'لا يمكن تطبيق صلاحية منع على شاشات الحوكمة (المستخدمون، الأدوار، سجل التدقيق)؛ إذا أردت إزالة صلاحيات إدارة النظام يُرجى تخفيض الدور بدلاً من ذلك.';

                    return $this->liveErrorResponse($request, $govMsg, [
                        'deny_permissions' => $govMsg,
                    ]);
                }
            }
        }

        $now = now();
        $expiresMap = (array) ($validated['permission_expires'] ?? []);
        $expiresHoursMap = (array) ($validated['permission_expires_hours'] ?? []);
        $defaultExpiresHours = $validated['default_expires_hours'] ?? null;
        $defaultExpires = null;
        if ($defaultExpiresHours !== null && $defaultExpiresHours !== '') {
            $defaultExpires = $now->copy()->addHours((int) $defaultExpiresHours);
        } elseif (! empty($validated['default_expires_at'])) {
            $rawDefault = trim((string) $validated['default_expires_at']);
            $defaultExpires = (str_contains($rawDefault, ':') || str_contains($rawDefault, 'T'))
                ? Carbon::parse($rawDefault)
                : Carbon::parse($rawDefault)->endOfDay();
        }

        $existingDirectByPerm = $user->directPermissions()->get()->keyBy(fn ($ov) => (string) $ov->permission_id);

        $resolveExpiry = static function ($permId) use ($expiresMap, $expiresHoursMap, $defaultExpires, $existingDirectByPerm, $now): ?Carbon {
            $pidStr = (string) $permId;

            if (array_key_exists($pidStr, $expiresHoursMap) && $expiresHoursMap[$pidStr] !== null && $expiresHoursMap[$pidStr] !== '') {
                $hours = (int) $expiresHoursMap[$pidStr];

                return $hours <= 0 ? null : $now->copy()->addHours($hours);
            }

            $raw = $expiresMap[$pidStr] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                $trimmed = trim($raw);

                return (str_contains($trimmed, ':') || str_contains($trimmed, 'T'))
                    ? Carbon::parse($trimmed)
                    : Carbon::parse($trimmed)->endOfDay();
            }

            if ($existingDirectByPerm->has($pidStr)) {
                $existingExp = $existingDirectByPerm->get($pidStr)?->pivot?->expires_at;

                return $existingExp ? Carbon::parse((string) $existingExp) : null;
            }

            return $defaultExpires;
        };

        $normalizeDirectMap = static function (array $items): array {
            $map = [];
            foreach ($items as $pid => $meta) {
                $expires = $meta['expires_at'] ?? null;
                $map[(string) $pid] = [
                    'effect' => strtolower((string) ($meta['effect'] ?? 'allow')),
                    'expires_at' => $expires ? Carbon::parse((string) $expires)->format('Y-m-d H:i:s') : null,
                ];
            }
            ksort($map);

            return $map;
        };
        $oldDirectMap = $normalizeDirectMap(
            $existingDirectByPerm->mapWithKeys(fn ($ov) => [
                (string) $ov->permission_id => [
                    'effect' => $ov->pivot?->effect ?? 'allow',
                    'expires_at' => $ov->pivot?->expires_at,
                ],
            ])->all()
        );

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

        $permissionsChanged = $normalizeDirectMap($syncPayload) !== $oldDirectMap;

        $user->directPermissions()->sync($syncPayload);
        AppUser::forgetAuthCache((string) $user->user_id);
        if ($permissionsChanged) {
            $this->policy->invalidateUserSessions([(string) $user->user_id], 'permissions');
        }
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_USER_DIRECT_PERMISSIONS', 'user_permissions', $user->user_id, null, [
            'username' => $user->username,
            'direct_allow_count' => count($permissionIds),
            'direct_deny_count' => count($denyPermissionIds),
            'changed' => $permissionsChanged,
        ]);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'users',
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
        $user = AppUser::withoutGlobalScope(ActiveOnlyScope::class)->findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل حالة حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if ($user->isSuperAdmin()) {
            $action = $user->is_active ? 'deactivate' : 'activate';
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, $action)) {
                abort(403, $superErr);
            }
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

        $oldActive = (bool) $user->is_active;
        $targetActive = ! $oldActive;

        DB::beginTransaction();
        try {
            if ($user->isSuperAdmin()) {
                $this->policy->lockSuperAdminMutations();
                if (! $targetActive && $this->policy->countActiveSuperAdmins((string) $user->user_id) < 1) {
                    DB::rollBack();

                    return $this->liveErrorResponse(request(), 'لا يمكن تعطيل هذا الحساب لأنه سيُبقي النظام بدون أي حساب مدير نظام (SUPER_ADMIN) نشط.');
                }
            }

            $user->is_active = $targetActive;
            if (! $user->is_active) {
                Cache::forget("user_active_session:{$user->user_id}");
                Cache::put("user_session_invalid_before:{$user->user_id}", (int) round(microtime(true) * 1000) + 1, now()->addDays(7));
                Cache::put("user_session_invalid_reason:{$user->user_id}", 'security', now()->addDays(7));
            }
            $user->save();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Failed to toggle user status', ['user_id' => $user->user_id, 'exception' => $e->getMessage()]);

            return $this->liveErrorResponse(request(), 'تعذر تحديث حالة الحساب.');
        }
        AppUser::forgetAuthCache((string) $user->user_id);

        AuditLogService::log('TOGGLE_USER_STATUS', 'app_users', $user->user_id, ['is_active' => $oldActive], ['is_active' => $user->is_active]);

        if ($oldActive && ! $user->is_active) {
            RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                (string) $user->user_id,
                'account_disabled',
                'تم تعطيل هذا الحساب من قبل مدير النظام.'
            ));
        }

        RealtimeDispatcher::dispatch(new SidebarTabUpdated(
            'users',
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
        $actingUser = AppUser::current();
        if ($actingUser && $user->isSuperAdmin()) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'unlock')) {
                abort(403, $superErr);
            }
        }
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        AuditLogService::log('UNLOCK_APP_USER', 'app_users', $user->user_id, null, [
            'username' => $user->username,
        ]);

        RealtimeDispatcher::dispatch(new SidebarTabUpdated('users'));

        return $this->liveSuccessResponse(request(), "تم فك قفل حساب المستخدم [{$user->username}] وتصفير محاولات الدخول الفاشلة.", [
            'user_id' => (string) $user->user_id,
            'is_locked' => false,
        ]);
    }

    public function lockAccount(Request $request, string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        $actingUser = AppUser::current();
        if ($actingUser && $user->isSuperAdmin()) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'lock')) {
                abort(403, $superErr);
            }
        }

        $minutes = max(5, min(1440, (int) $request->input('minutes', 30)));
        $lockedUntil = now()->addMinutes($minutes);

        DB::beginTransaction();
        try {
            if ($user->isSuperAdmin()) {
                $this->policy->lockSuperAdminMutations();
                if ($this->policy->countActiveSuperAdmins((string) $user->user_id) < 1) {
                    DB::rollBack();

                    return $this->liveErrorResponse($request, 'لا يمكن قفل هذا الحساب لأنه سيُبقي النظام بدون أي حساب مدير نظام (SUPER_ADMIN) نشط.');
                }
            }

            $user->forceFill([
                'locked_until' => $lockedUntil,
            ])->save();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Failed to lock app user', ['user_id' => $user->user_id, 'exception' => $e->getMessage()]);

            return $this->liveErrorResponse($request, 'تعذر قفل الحساب.');
        }
        Cache::forget("user_active_session:{$user->user_id}");

        Cache::put("user_session_invalid_before:{$user->user_id}", (int) round(microtime(true) * 1000), now()->addDays(30));
        Cache::put("user_session_invalid_reason:{$user->user_id}", 'security', now()->addDays(30));

        AuditLogService::log('LOCK_APP_USER', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'locked_until' => $lockedUntil->toIso8601String(),
        ]);

        RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
            (string) $user->user_id,
            'account_locked',
            "تم قفل حسابك مؤقتاً لمدة {$minutes} دقيقة من قبل مدير النظام."
        ));

        RealtimeDispatcher::dispatch(new SidebarTabUpdated('users'));

        return $this->liveSuccessResponse($request, "تم قفل حساب المستخدم [{$user->username}] لمدة {$minutes} دقيقة.", [
            'user_id' => (string) $user->user_id,
            'is_locked' => true,
        ]);
    }

    public function forcePasswordReset(string $id)
    {
        $user = $this->resolveManageableTargetUser($id);
        $actingUser = AppUser::current();
        if ($actingUser && $user->isSuperAdmin()) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'force_password_change')) {
                return $this->liveErrorResponse(request(), $superErr);
            }
        }
        $user->forceFill(['force_password_change' => true])->save();

        AuditLogService::log('FORCE_PASSWORD_CHANGE', 'app_users', $user->user_id, null, [
            'username' => $user->username,
        ]);

        RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
            (string) $user->user_id,
            'force_password_change',
            'مطلوب تغيير كلمة المرور الحالية قبل متابعة استخدام النظام.'
        ));

        RealtimeDispatcher::dispatch(new SidebarTabUpdated('users'));

        return $this->liveSuccessResponse(request(), "سيتم إلزام المستخدم [{$user->username}] بتغيير كلمة المرور عند الدخول التالي.", [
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

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'حذف حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if ($user->isSuperAdmin()) {
            if ($superErr = $this->policy->superAdminActionError($actingUser, $user, 'delete')) {
                abort(403, $superErr);
            }
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->policy->assertActorCanManageExistingUser($actingUser, $user);
        }

        if (strtolower((string) $user->username) === 'admin') {
            return $this->liveErrorResponse(request(), 'لا يمكن تعطيل حساب المدير العام الأساسي للنظام.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return $this->liveErrorResponse(request(), 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        DB::beginTransaction();
        try {
            if ($user->isSuperAdmin()) {
                $this->policy->lockSuperAdminMutations();
                if ($this->policy->countActiveSuperAdmins((string) $user->user_id) < 1) {
                    DB::rollBack();

                    return $this->liveErrorResponse(request(), 'لا يمكن تعطيل هذا الحساب لأنه سيُبقي النظام بدون أي حساب مدير نظام (SUPER_ADMIN) نشط.');
                }
            }
            $oldActive = (bool) $user->is_active;
            $user->forceFill([
                'is_active' => false,
            ])->save();
            Cache::forget("user_active_session:{$user->user_id}");
            Cache::put("user_session_invalid_before:{$user->user_id}", (int) round(microtime(true) * 1000) + 1, now()->addDays(7));
            Cache::put("user_session_invalid_reason:{$user->user_id}", 'security', now()->addDays(7));
            AppUser::forgetAuthCache((string) $user->user_id);

            AuditLogService::log('DISABLE_APP_USER', 'app_users', $id, ['is_active' => $oldActive], ['is_active' => false]);

            DB::commit();

            if ($oldActive) {
                RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                    (string) $user->user_id,
                    'account_disabled',
                    'تم تعطيل هذا الحساب من قبل مدير النظام.'
                ));
            }

            RealtimeDispatcher::dispatch(new SidebarTabUpdated(
                'users',
                $actingUser?->user_id ? (string) $actingUser->user_id : null
            ));

            return $this->liveSuccessResponse(request(), "تم تعطيل حساب المستخدم [{$user->username}] (نشط = 0) بنجاح.", [
                'user_id' => (string) $id,
                'is_active' => false,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to disable app user', ['user_id' => $id, 'exception' => $e->getMessage()]);

            return $this->liveErrorResponse(request(), 'تعذر تعطيل الحساب.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function liveSuccessResponse(Request $request, string $message, array $payload = []): JsonResponse|RedirectResponse
    {
        return $this->respondLiveSuccess($request, $message, $payload);
    }

    /**
     * @param  array<string, string|list<string>>|null  $errors
     */
    private function liveErrorResponse(Request $request, string $message, ?array $errors = null, int $status = 422): JsonResponse|RedirectResponse
    {
        return $this->respondLiveError($request, $message, $errors, $status);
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
        $scopeModeUi = $validated['scope_mode_ui'] ?? null;
        $requestedUnitId = ! empty($validated['scope_unit_id']) ? (string) $validated['scope_unit_id'] : null;
        $requestedScope = $validated['scope_level'] ?? null;

        if ($scopeModeUi === 'unit') {
            if (! $requestedUnitId) {
                return ['unit', 'all', null, [], false, [
                    'scope_unit_id' => 'يجب تحديد الوحدة التنظيمية المرتبطة بهذا النطاق المكاني.',
                ]];
            }
            $selectedUnitForMode = OrganizationalUnit::with('unitType')->find($requestedUnitId);
            if ($selectedUnitForMode) {
                $requestedScope = $selectedUnitForMode->effectiveScopeLevel();
            }
        } elseif ($scopeModeUi === 'self') {
            $requestedScope = 'self';
            $requestedUnitId = null;
        }

        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes] = $this->policy->resolveRoleScopeAndDomain(
            $roleIds,
            $requestedScope,
            $validated['data_domain'] ?? null,
            $requestedUnitId,
            null,
            $request->boolean('role_driven')
        );

        if ($scopeLevel === 'self' && ! empty($requestedUnitId)) {
            return [$scopeLevel, 'self', null, [], false, [
                'scope_unit_id' => 'لا يمكن إسناد وحدة تنظيمية أو نطاق لمستخدم على مستوى الملف الشخصي.',
            ]];
        }
        if ($scopeLevel === 'self') {
            $scopeUnitId = null;
            $dataDomain = 'self';
            $allowedStaffTypes = [];
        } elseif (! empty($scopeUnitId)) {
            $selectedUnit = OrganizationalUnit::with('unitType')->find($scopeUnitId);
            if ($selectedUnit) {
                $scopeLevel = $selectedUnit->effectiveScopeLevel();
            }
            $dataDomain = StaffConstants::normalizeUiDataDomain($dataDomain);
        } else {
            $dataDomain = StaffConstants::normalizeUiDataDomain($dataDomain);
        }

        $isActive = $request->boolean('is_active', true);
        $isUnitScoped = in_array($scopeLevel, StaffConstants::UNIT_SCOPED_LEVELS, true);
        $isUnitManager = false;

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
}
