<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\ArabicSearchService;
use App\Services\AuditLogService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = AppUser::with(['roles.permissions', 'directPermissions', 'scopeUnit.parent', 'employee']);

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

        $users = $query->latest('created_at')->paginate(20)->withQueryString();

        $roles = AppRole::with('permissions')
            ->withCount('users')
            ->orderBy('role_name')
            ->get();
        $permissions = AppPermission::orderBy('sort_order')->orderBy('screen_name')->orderBy('operation_name')->get();

        $activeTab = $request->get('tab') === 'matrix' ? 'matrix' : 'users';
        $matrixMode = $request->get('mode') === 'users' ? 'users' : 'roles';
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
        $requestedUserId = (string) $request->get('user_id', '');
        if ($requestedUserId !== '' && Str::isUuid($requestedUserId)) {
            $activeMatrixUser = AppUser::with($matrixUserWith)->find($requestedUserId);
        }
        if (! $activeMatrixUser) {
            $activeMatrixUser = AppUser::with($matrixUserWith)->orderBy('username')->first();
        }
        $selectedUserId = $activeMatrixUser?->user_id;

        $units = OrganizationalUnit::whereHas('unitType', fn ($q) => $q->where('type_code', '!=', 'university'))
            ->orderBy('unit_name_ar')
            ->get();

        $stats = [
            'total_users' => AppUser::count(),
            'active_users' => AppUser::where('is_active', true)->count(),
            'system_admins' => AppUser::where('scope_level', 'system')->count(),
            'total_roles' => AppRole::count(),
        ];

        return view('users.index', compact(
            'users',
            'roles',
            'permissions',
            'activeMatrixUser',
            'activeTab',
            'matrixMode',
            'selectedRoleId',
            'selectedUserId',
            'units',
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
                'currentUnitAssignment.organizationalUnit:organizational_unit_id,unit_name_ar',
                'latestUnitAssignment.organizationalUnit:organizational_unit_id,unit_name_ar',
            ])
            ->approvedOnly()
            ->where('is_active_record', true)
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

        return response()->json($employees->map(fn (Employee $emp) => [
            'employee_id' => $emp->employee_id,
            'full_name_ar' => $emp->full_name_ar,
            'employee_number' => $emp->employee_number,
            'unit_name' => $emp->current_unit?->unit_name_ar,
        ])->values());
    }

    public function matrixSearch(Request $request)
    {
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

    public function store(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:app_users,username'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'role_id' => 'nullable|exists:app_roles,role_id',
            'role_ids' => 'required_without:role_id|array|min:1',
            'role_ids.*' => 'exists:app_roles,role_id',
            'scope_level' => 'nullable|in:self,department,faculty,university,system',
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,self,academic,administrative,contractor,academic_and_contractor,dispatched,legal',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
            'employee_id' => 'nullable|exists:employees,employee_id|unique:app_users,employee_id',
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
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

        $hasSuperRole = $this->hasSuperAdminRoleId($roleIds);
        $hasReservedAdminRole = $this->hasReservedAdminRoleId($roleIds);
        $hasSelfRole = $this->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');

        if ($hasSuperRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'تعيين دور مدير النظام (SUPER_ADMIN) محصور بمدير النظام فقط.');
        }

        if ($hasReservedAdminRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'تعيين الأدوار الإدارية العليا محصور بمدير النظام فقط.');
        }

        if ($hasSuperRole && $hasSelfRole) {
            return back()->withInput()->withErrors([
                'role_ids' => 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.',
            ]);
        }

        $username = trim($validated['username']);
        if (AppUser::whereRaw('LOWER(username) = LOWER(?)', [$username])->exists()) {
            return back()->withInput()->withErrors([
                'username' => 'اسم المستخدم هذا محجوز مسبقاً.',
            ]);
        }

        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes] = $this->resolveRoleScopeAndDomain(
            $roleIds,
            $validated['scope_level'] ?? null,
            $validated['data_domain'] ?? null,
            $validated['scope_unit_id'] ?? null,
            $request->has('allowed_staff_types') ? ($validated['allowed_staff_types'] ?? []) : null,
            $request->boolean('role_driven')
        );

        if (in_array($scopeLevel, ['faculty', 'department'], true) && empty($scopeUnitId)) {
            return back()->withInput()->withErrors([
                'scope_unit_id' => 'يجب تحديد الكلية أو الوحدة التنظيمية لهذا الدور.',
            ]);
        }

        if ($hasSuperRole && $request->filled('scope_level') && $validated['scope_level'] !== 'system') {
            return back()->withInput()->withErrors([
                'scope_level' => 'دور مدير النظام (SUPER_ADMIN) يرتبط حصراً بنطاق إدارة النظام الشاملة (system).',
            ]);
        }

        if ($hasSuperRole) {
            $scopeLevel = 'system';
            $dataDomain = 'all';
            $scopeUnitId = null;
            $allowedStaffTypes = ['all'];
        }

        if ($scopeLevel === 'system' && ! $hasSuperRole) {
            return back()->withInput()->withErrors([
                'scope_level' => 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.',
            ]);
        }

        $selfRoleModel = $hasSelfRole && ! $hasSuperRole ? AppRole::where('role_code', 'EMPLOYEE_SELF')->first() : null;
        $directPermissionIds = $hasSuperRole
            ? ($validated['direct_permission_ids'] ?? [])
            : $this->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], $selfRoleModel);

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageTargetScope(
                $actingUser,
                $scopeLevel,
                $scopeUnitId,
                $allowedStaffTypes,
                $dataDomain,
                $validated['employee_id'] ?? null
            );
            $this->assertActorCanAssignRoles($actingUser, $roleIds);
            $this->assertActorCanGrantPermissions($actingUser, $directPermissionIds);
        }

        DB::beginTransaction();
        try {
            $user = AppUser::create([
                'username' => trim($validated['username']),
                'password_hash' => Hash::make($validated['password']),
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'allowed_staff_types' => $allowedStaffTypes,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $request->boolean('is_active', true),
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

            DB::commit();

            return back()->with('success', "تم إنشاء حساب المستخدم [{$user->username}] بنجاح وتطبيق صلاحيات الدور المحدد.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create app user', ['exception' => $e->getMessage()]);

            return back()->withInput($request->except(['password']))->with('error', 'تعذر إنشاء الحساب بسبب تعارض أو خطأ غير متوقع، يرجى مراجعة البيانات.');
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
            $this->assertActorCanManageExistingUser($actingUser, $user);
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', "unique:app_users,username,{$user->user_id},user_id"],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
            'role_id' => 'nullable|exists:app_roles,role_id',
            'role_ids' => 'required_without:role_id|array|min:1',
            'role_ids.*' => 'exists:app_roles,role_id',
            'scope_level' => 'nullable|in:self,department,faculty,university,system',
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'data_domain' => 'nullable|in:all,self,academic,administrative,contractor,academic_and_contractor,dispatched,legal',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
            'employee_id' => "nullable|exists:employees,employee_id|unique:app_users,employee_id,{$user->user_id},user_id",
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
        ], [
            'username.regex' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام ونقاط أو شرطات فقط بدون مسافات أو علامات خاصة.',
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->hasSuperAdminRoleId($roleIds);
        $hasReservedAdminRole = $this->hasReservedAdminRoleId($roleIds);
        $hasSelfRole = $this->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');
        $isActive = $request->boolean('is_active', true);

        if ($hasSuperRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'منح دور مدير النظام (SUPER_ADMIN) محصور بمدير النظام فقط.');
        }

        if ($hasReservedAdminRole && ! $actingUser->isSuperAdmin()) {
            abort(403, 'منح الأدوار الإدارية العليا محصور بمدير النظام فقط.');
        }

        $newUsername = trim($validated['username']);
        $isCoreAdmin = strtolower((string) $user->getOriginal('username', $user->username)) === 'admin';

        if ($isCoreAdmin) {
            if (strtolower($newUsername) !== 'admin') {
                return back()->withInput()->withErrors([
                    'username' => 'لا يمكن تغيير اسم المستخدم لحساب المدير العام الأساسي (admin).',
                ]);
            }
            if (! $isActive) {
                return back()->withInput()->with('error', 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
            }
            if (! $hasSuperRole) {
                return back()->withInput()->withErrors([
                    'role_ids' => 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) عن الحساب الرئيسي admin.',
                ]);
            }
        }

        if (AppUser::where('user_id', '!=', $user->user_id)->whereRaw('LOWER(username) = LOWER(?)', [$newUsername])->exists()) {
            return back()->withInput()->withErrors([
                'username' => 'اسم المستخدم هذا محجوز مسبقاً لحساب آخر.',
            ]);
        }

        if ($user->user_id === Session::get('logged_user_id') && ! $isActive) {
            return back()->withInput()->with('error', 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        if ($hasSuperRole && $hasSelfRole) {
            return back()->withInput()->withErrors([
                'role_ids' => 'لا يمكن الجمع بين دور مدير النظام (SUPER_ADMIN) ودور الخدمة الذاتية للموظف.',
            ]);
        }

        [$scopeLevel, $dataDomain, $scopeUnitId, $allowedStaffTypes] = $this->resolveRoleScopeAndDomain(
            $roleIds,
            $validated['scope_level'] ?? null,
            $validated['data_domain'] ?? null,
            $validated['scope_unit_id'] ?? null,
            $request->has('allowed_staff_types') ? ($validated['allowed_staff_types'] ?? []) : null,
            $request->boolean('role_driven')
        );

        if (in_array($scopeLevel, ['faculty', 'department'], true) && empty($scopeUnitId)) {
            return back()->withInput()->withErrors([
                'scope_unit_id' => 'يجب تحديد الكلية أو الوحدة التنظيمية لهذا الدور.',
            ]);
        }

        if ($hasSuperRole && $request->filled('scope_level') && $validated['scope_level'] !== 'system') {
            return back()->withInput()->withErrors([
                'scope_level' => 'دور مدير النظام (SUPER_ADMIN) يرتبط حصراً بنطاق إدارة النظام الشاملة (system).',
            ]);
        }

        if ($hasSuperRole) {
            $scopeLevel = 'system';
            $dataDomain = 'all';
            $scopeUnitId = null;
            $allowedStaffTypes = ['all'];
        }

        if ($scopeLevel === 'system' && ! $hasSuperRole) {
            return back()->withInput()->withErrors([
                'scope_level' => 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.',
            ]);
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageTargetScope(
                $actingUser,
                $scopeLevel,
                $scopeUnitId,
                $allowedStaffTypes,
                $dataDomain,
                $validated['employee_id'] ?? null
            );
            $this->assertActorCanAssignRoles($actingUser, $roleIds);
            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $candidateDirectIds = $this->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], null);
                $this->assertActorCanGrantPermissions($actingUser, $candidateDirectIds);
            }
        }

        DB::beginTransaction();
        try {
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
                || (string) ($user->data_domain ?? 'all') !== (string) $dataDomain
                || $oldStaffTypesSorted !== $newStaffTypesSorted;

            $data = [
                'username' => $newUsername,
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'allowed_staff_types' => $allowedStaffTypes,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
            ];

            if ($passwordChanged) {
                $data['password_hash'] = Hash::make($validated['password']);
            }

            if ($securityChanged) {
                $newSessionToken = bin2hex(random_bytes(32));
                $data['active_session_id'] = hash('sha256', $newSessionToken);
                if ((string) $user->user_id === (string) Session::get('logged_user_id') && $isActive) {
                    Session::put('logged_session_token', $newSessionToken);
                }
            }

            $user->update($data);
            $user->roles()->sync($roleIds);
            $freshUser = $user->fresh('roles');

            $directPermissionsChanged = false;
            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $directPermissionIds = $hasSuperRole
                    ? ($validated['direct_permission_ids'] ?? [])
                    : $this->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], null, $freshUser);
                $user->directPermissions()->sync($directPermissionIds);
                $directPermissionsChanged = collect($directPermissionIds)->sort()->values()->all() !== $oldDirectIdsSorted;
            } elseif (! $hasSuperRole) {
                $existingDirectIds = $user->directPermissions()->pluck('app_permissions.permission_id')->all();
                if (! empty($existingDirectIds)) {
                    $cleanedIds = $this->filterOutSystemOnlyPermissions($existingDirectIds, null, $freshUser, true);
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

            if ($securityChanged) {
                ApiToken::where('user_id', $user->user_id)->delete();
            }

            AuditLogService::log('UPDATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
            ]);

            DB::commit();
            AppUser::forgetAuthCache((string) $user->user_id);

            return back()->with('success', "تم تحديث حساب المستخدم [{$user->username}] بنجاح.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update app user', ['user_id' => $user->user_id, 'exception' => $e->getMessage()]);

            return back()->with('error', 'تعذر تعديل الحساب بسبب تعارض في البيانات أو خطأ غير متوقع.');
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
            $this->assertActorCanManageExistingUser($actingUser, $user);
        }

        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:app_permissions,permission_id',
            'scope_level' => 'nullable|in:self,department,faculty,university,system',
            'scope_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
        ]);

        if ($request->boolean('scope_configured')) {
            $newScope = $validated['scope_level'] ?? $user->scope_level;
            if (strtolower((string) $user->username) === 'admin' && $newScope !== 'system') {
                return back()->withInput()->with('error', 'لا يمكن خفض النطاق الإداري لحساب المدير العام الأساسي عن مستوى النظام.');
            }
            if ($newScope === 'system' && ! $user->hasRole('SUPER_ADMIN')) {
                return back()->withInput()->with('error', 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            $newUnit = in_array($newScope, ['faculty', 'department'], true)
                ? ($validated['scope_unit_id'] ?? $user->scope_unit_id)
                : ($newScope === 'self' ? ($validated['scope_unit_id'] ?? $user->scope_unit_id) : null);

            if (in_array($newScope, ['faculty', 'department'], true) && empty($newUnit)) {
                return back()->withInput()->with('error', 'يجب تحديد الوحدة التنظيمية (الكلية/القسم) لهذا النطاق المكاني.');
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
            $newDomain = $this->deriveLegacyDomain($newScope, $staffTypes);

            if (! $actingUser->isSuperAdmin()) {
                $this->assertActorCanManageTargetScope(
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
                'allowed_staff_types' => $staffTypes,
                'data_domain' => $newDomain,
            ]);
        }

        $permissionIds = $this->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], null, $user);
        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        $user->directPermissions()->sync($permissionIds);
        AppUser::forgetAuthCache((string) $user->user_id);
        $this->rotateSecurityTokensForUser($user);
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_USER_DIRECT_PERMISSIONS', 'user_permissions', $user->user_id, null, [
            'username' => $user->username,
            'direct_permissions_count' => count($permissionIds),
        ]);

        if ($request->input('redirect_tab') === 'matrix') {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $user->user_id])
                ->with('success', "تم تحديث الصلاحيات الاستثنائية للمستخدم [{$user->username}] بنجاح.");
        }

        return back()->with('success', "تم تحديث الصلاحيات الاستثنائية للمستخدم [{$user->username}] بنجاح.");
    }

    public function toggleStatus($id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل حالة حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageExistingUser($actingUser, $user);
        }

        if (strtolower((string) $user->username) === 'admin') {
            return back()->with('error', 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return back()->with('error', 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        $user->is_active = ! $user->is_active;
        if (! $user->is_active) {
            $user->active_session_id = hash('sha256', bin2hex(random_bytes(32)));
            ApiToken::where('user_id', $user->user_id)->delete();
        }
        $user->save();
        AppUser::forgetAuthCache((string) $user->user_id);

        AuditLogService::log('TOGGLE_USER_STATUS', 'app_users', $user->user_id, null, ['is_active' => $user->is_active]);

        $statusText = $user->is_active ? 'تفعيل' : 'تعطيل';

        return back()->with('success', "تم {$statusText} حساب المستخدم [{$user->username}] بنجاح.");
    }

    public function destroy($id)
    {
        $user = AppUser::findOrFail($id);
        $actingUser = AppUser::current();

        if (! $actingUser || ($user->isSuperAdmin() && ! $actingUser->isSuperAdmin())) {
            abort(403, 'حذف حساب مدير النظام محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageExistingUser($actingUser, $user);
        }

        if (strtolower((string) $user->username) === 'admin') {
            return back()->with('error', 'لا يمكن حذف حساب المدير العام الأساسي للنظام.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return back()->with('error', 'لا يمكنك حذف حسابك الحالي أثناء تسجيل الدخول به.');
        }

        if (
            ChangeRequest::where('requested_by_user_id', $id)->exists()
            || ChangeRequestApproval::where('approver_user_id', $id)->exists()
        ) {
            return back()->with('error', 'لا يمكن حذف هذا المستخدم لارتباطه بطلبات تعديل أو موافقات مسجلة في سجل سير العمل؛ يمكنك تعطيل الحساب بدلاً من الحذف.');
        }

        DB::beginTransaction();
        try {
            $username = $user->username;
            ApiToken::where('user_id', $user->user_id)->delete();
            $user->roles()->detach();
            $user->directPermissions()->detach();
            $user->delete();

            AuditLogService::log('DELETE_APP_USER', 'app_users', $id, null, ['deleted_username' => $username]);

            DB::commit();

            return back()->with('success', "تم حذف حساب المستخدم [{$username}] بنجاح.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete app user', ['user_id' => $id, 'exception' => $e->getMessage()]);

            return back()->with('error', 'تعذر حذف الحساب لارتباطه بسجلات نظامية أخرى.');
        }
    }

    public function updateRolePermissions(Request $request)
    {
        $validated = $request->validate([
            'role_id' => 'required|exists:app_roles,role_id',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:app_permissions,permission_id',
            'default_scope_level' => 'nullable|in:self,department,faculty,university,system',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
        ]);

        $role = AppRole::with('permissions')->findOrFail($validated['role_id']);
        $actingUser = AppUser::current();
        if (! $actingUser || ($this->isPrivilegedSystemOrUniversityAdminRoleCode($role->role_code) && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل صلاحيات الأدوار الإدارية السيادية أو الجامعية العليا محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageRole($actingUser, $role);
        }

        $previousScopeLevel = $role->effectiveScopeLevel();
        $permissionIds = $this->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], $role);

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanGrantPermissions($actingUser, $permissionIds);
        }

        if ($request->boolean('scope_configured') || $request->has('default_scope_level') || $request->has('allowed_staff_types')) {
            $scopeLevel = $validated['default_scope_level'] ?? $role->effectiveScopeLevel();
            if ($role->role_code === 'SUPER_ADMIN' && $scopeLevel !== 'system') {
                return back()->withInput()->with('error', 'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN) عن مستوى النظام.');
            }
            if ($scopeLevel === 'system' && $role->role_code !== 'SUPER_ADMIN') {
                return back()->withInput()->with('error', 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            $staffTypes = $scopeLevel === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'] ?? $role->effectiveStaffTypes());
            $legacyDomain = $this->deriveLegacyDomain($scopeLevel, $staffTypes);

            if (! $actingUser->isSuperAdmin()) {
                $this->assertActorCanManageTargetScope($actingUser, $scopeLevel, null, $staffTypes, $legacyDomain);
            }

            $role->permissions()->sync($permissionIds);
            $role->update([
                'default_scope_level' => $scopeLevel,
                'allowed_staff_types' => $staffTypes,
            ]);

            $applyToAll = $request->boolean('apply_scope_to_users');
            $crossedSelfBoundary = $previousScopeLevel !== $scopeLevel
                && ($previousScopeLevel === 'self' || $scopeLevel === 'self');
            $upgradeStaleSelfUsers = $scopeLevel !== 'self' && $role->role_code === 'EMPLOYEE_SELF';

            // عدم طمس النطاقات الفردية (مثل نطاق القسم لرئيس قسم) إلا عند طلب المزامنة صراحة أو عند نقل الدور من/إلى النطاق الذاتي
            if ($applyToAll || $crossedSelfBoundary || $upgradeStaleSelfUsers) {
                $roleUsers = $role->users()->with(['employee.currentUnitAssignment'])->withCount('roles')->get();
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
                    if (! in_array($scopeLevel, ['faculty', 'department'], true)) {
                        $userUpdates['scope_unit_id'] = null;
                    } elseif (empty($rUser->scope_unit_id)) {
                        $unitId = $rUser->employee?->currentUnitAssignment?->organizational_unit_id;
                        if ($unitId) {
                            $userUpdates['scope_unit_id'] = $unitId;
                        }
                    }
                    $rUser->update($userUpdates);
                }
            }
        } else {
            $role->permissions()->sync($permissionIds);
        }

        $this->rotateSecurityTokensForUsers($role->users()->pluck('app_users.user_id')->all());
        StaffConstants::clearStatsCache();

        AuditLogService::log('UPDATE_ROLE_PERMISSIONS', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'permissions_count' => count($permissionIds),
            'default_scope_level' => $role->default_scope_level,
            'allowed_staff_types' => $role->allowed_staff_types,
        ]);

        return redirect()
            ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            ->with('success', "تم تحديث مصفوفة الصلاحيات والنطاق للدور [{$role->role_name}] بنجاح.");
    }

    public function storeRole(Request $request)
    {
        $actingUser = AppUser::current();
        if (! $actingUser) {
            abort(403);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:100', 'not_regex:/[\'"`<>]/', 'unique:app_roles,role_name'],
            'role_code' => 'required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code',
            'description' => 'nullable|string|max:500',
            'copy_from_role_id' => 'nullable|exists:app_roles,role_id',
            'default_scope_level' => 'nullable|in:self,department,faculty,university',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $roleCode = strtoupper(trim($validated['role_code']));
        if (! $actingUser->isSuperAdmin() && $this->isPrivilegedSystemOrUniversityAdminRoleCode($roleCode)) {
            abort(403, 'إنشاء الأدوار الإدارية السيادية أو الجامعية العليا محصور بمدير النظام فقط.');
        }

        if (AppRole::where('role_code', $roleCode)->exists()) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
                ->withInput()
                ->withErrors(['role_code' => 'رمز الدور مستخدم مسبقاً.']);
        }

        $defaultScope = $validated['default_scope_level'] ?? null;
        $defaultStaffTypes = isset($validated['allowed_staff_types'])
            ? StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'])
            : null;

        if (! $actingUser->isSuperAdmin()) {
            $defaultScope = $defaultScope ?? ($actingUser->scope_level ?? 'faculty');
            $defaultStaffTypes = $defaultScope === 'self'
                ? []
                : ($defaultStaffTypes ?? $actingUser->effectiveStaffTypes());
            $this->assertActorCanManageTargetScope(
                $actingUser,
                $defaultScope,
                null,
                $defaultStaffTypes,
                $this->deriveLegacyDomain($defaultScope, $defaultStaffTypes)
            );
        }

        $copyIds = [];
        if (! empty($validated['copy_from_role_id'])) {
            $sourceRole = AppRole::with('permissions')->find($validated['copy_from_role_id']);
            if ($sourceRole) {
                if (! $actingUser->isSuperAdmin()) {
                    $this->assertActorCanManageRole($actingUser, $sourceRole);
                }
                $copyIds = $this->filterOutSystemOnlyPermissions(
                    $sourceRole->permissions->pluck('permission_id')->all()
                );
                if (! $actingUser->isSuperAdmin()) {
                    $this->assertActorCanGrantPermissions($actingUser, $copyIds);
                }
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

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                ->with('success', "تم إنشاء الدور [{$role->role_name}] بنجاح. يمكنك الآن تحديد صلاحياته في المصفوفة.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to store app role', ['exception' => $e->getMessage()]);

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
                ->with('error', 'تعذر إنشاء الدور حالياً، يرجى التحقق من عدم تكرار الاسم أو الرمز.');
        }
    }

    public function updateRole(Request $request, string $roleId)
    {
        $role = AppRole::with('permissions')->findOrFail($roleId);
        $actingUser = AppUser::current();
        if (! $actingUser || ($this->isPrivilegedSystemOrUniversityAdminRoleCode($role->role_code) && ! $actingUser->isSuperAdmin())) {
            abort(403, 'تعديل الأدوار الإدارية السيادية أو الجامعية العليا محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageRole($actingUser, $role);
        }

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:100', 'not_regex:/[\'"`<>]/', "unique:app_roles,role_name,{$role->role_id},role_id"],
            'role_code' => "required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code,{$role->role_id},role_id",
            'description' => 'nullable|string|max:500',
            'default_scope_level' => 'nullable|in:self,department,faculty,university,system',
            'allowed_staff_types' => 'nullable|array',
            'allowed_staff_types.*' => 'in:all,academic,administrative,retired',
        ], [
            'role_name.not_regex' => 'اسم الدور يحتوي على رموز غير مسموحة (مثل علامات التنصيص أو الأقواس الزاوية).',
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $newCode = strtoupper(trim($validated['role_code']));
        if (! $actingUser->isSuperAdmin() && $this->isPrivilegedSystemOrUniversityAdminRoleCode($newCode)) {
            abort(403, 'تسمية أو ترقية دور إلى رمز إداري سيادي أو جامعي أعلى محصور بمدير النظام فقط.');
        }
        if (array_key_exists($role->role_code, StaffConstants::ROLE_PROFILES) && $newCode !== $role->role_code) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                ->with('error', "لا يمكن تغيير رمز الدور الأساسي للنظام ({$role->role_code}).");
        }

        $updatePayload = [
            'role_name' => trim($validated['role_name']),
            'role_code' => $newCode,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
        ];

        $scopeChanged = false;
        if ($request->has('default_scope_level') || $request->has('allowed_staff_types')) {
            $targetScope = $validated['default_scope_level'] ?? $role->effectiveScopeLevel();
            if ($role->role_code === 'SUPER_ADMIN' && $targetScope !== 'system') {
                return redirect()
                    ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                    ->with('error', 'لا يمكن خفض النطاق الافتراضي لدور مدير النظام (SUPER_ADMIN).');
            }
            if ($targetScope === 'system' && $role->role_code !== 'SUPER_ADMIN') {
                return redirect()
                    ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                    ->with('error', 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            $targetStaffTypes = $targetScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'] ?? $role->effectiveStaffTypes());

            if (! $actingUser->isSuperAdmin()) {
                $this->assertActorCanManageTargetScope(
                    $actingUser,
                    $targetScope,
                    null,
                    $targetStaffTypes,
                    $this->deriveLegacyDomain($targetScope, $targetStaffTypes)
                );
            }

            $updatePayload['default_scope_level'] = $targetScope;
            $updatePayload['allowed_staff_types'] = $targetStaffTypes;
            $scopeChanged = true;
        }

        $previousCode = $role->role_code;
        $role->update($updatePayload);

        if ($scopeChanged || $newCode !== $previousCode) {
            $this->rotateSecurityTokensForUsers($role->users()->pluck('app_users.user_id')->all());
        }

        AuditLogService::log('UPDATE_APP_ROLE', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'role_name' => $role->role_name,
        ]);

        return redirect()
            ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
            ->with('success', "تم تحديث بيانات الدور [{$role->role_name}] بنجاح.");
    }

    public function destroyRole(string $roleId)
    {
        $role = AppRole::with('permissions')->withCount('users')->findOrFail($roleId);
        $actingUser = AppUser::current();

        if (! $actingUser || ($this->isPrivilegedSystemOrUniversityAdminRoleCode($role->role_code) && ! $actingUser->isSuperAdmin())) {
            abort(403, 'حذف الأدوار الإدارية السيادية أو الجامعية العليا محصور بمدير النظام فقط.');
        }

        if (! $actingUser->isSuperAdmin()) {
            $this->assertActorCanManageRole($actingUser, $role);
        }

        if (array_key_exists($role->role_code, StaffConstants::ROLE_PROFILES)) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                ->with('error', "لا يمكن حذف الدور القياسي الأساسي ({$role->role_name}).");
        }

        if ($role->users_count > 0) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                ->with('error', "لا يمكن حذف الدور [{$role->role_name}] لارتباطه بـ ({$role->users_count}) مستخدمين؛ قم بتغيير أدوارهم أولاً.");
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

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
                ->with('success', "تم حذف الدور [{$roleName}] بنجاح.");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete app role', ['role_id' => $roleId, 'exception' => $e->getMessage()]);

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $roleId])
                ->with('error', 'تعذر حذف الدور لارتباطه بسجلات قائمة.');
        }
    }

    /**
     * اشتقاق النطاق المكاني والنوعي (متعدد الفئات) مع التوافق مع الأدوار المحددة في قاعدة البيانات وStaffConstants.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: list<string>}
     */
    private function filterOutSystemOnlyPermissions(
        array $permissionIds,
        ?AppRole $role = null,
        ?AppUser $targetUser = null,
        bool $stripSelfExcluded = false
    ): array {
        $systemOnlyIds = AppPermission::where(function ($q) {
            $q->whereIn('screen_key', StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS);
            foreach (StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS as $prefix) {
                $q->orWhere('permission_code', 'like', $prefix.'.%');
            }
        })->pluck('permission_id')->all();

        $filtered = array_values(array_diff($permissionIds, $systemOnlyIds));

        $isSelfTarget = ($role && $role->role_code === 'EMPLOYEE_SELF')
            || ($targetUser && $targetUser->isSelfOnly());
        if ($stripSelfExcluded && $isSelfTarget) {
            $selfExcludedIds = AppPermission::where(function ($q) {
                $q->whereIn('screen_key', StaffConstants::EMPLOYEE_SELF_EXCLUDED_SCREENS);
                foreach (StaffConstants::EMPLOYEE_SELF_EXCLUDED_SCREENS as $prefix) {
                    $q->orWhere('permission_code', 'like', $prefix.'.%');
                }
            })->pluck('permission_id')->all();

            $filtered = array_values(array_diff($filtered, $selfExcludedIds));
        }

        if ($role && $role->role_code === 'SUPER_ADMIN') {
            $existingSystemIds = $role->permissions()
                ->whereIn('app_permissions.permission_id', $systemOnlyIds)
                ->pluck('app_permissions.permission_id')
                ->all();

            return $this->enforceViewPrerequisite(
                array_values(array_unique(array_merge($filtered, $existingSystemIds))),
                $targetUser
            );
        }

        return $this->enforceViewPrerequisite($filtered, $targetUser);
    }

    /**
     * منع منح أي صلاحية تابعة لشاشة (إضافة/تعديل/حذف/تصدير/اعتماد) دون وجود صلاحية العرض لها.
     */
    private function enforceViewPrerequisite(array $permissionIds, ?AppUser $targetUser = null): array
    {
        if (empty($permissionIds)) {
            return [];
        }

        $perms = AppPermission::whereIn('permission_id', $permissionIds)
            ->get(['permission_id', 'screen_key', 'action_key', 'permission_code'])
            ->keyBy('permission_id');

        $resolveMeta = static function (AppPermission $perm): array {
            $meta = StaffConstants::PERMISSION_METADATA[$perm->permission_code] ?? [];

            return [
                'screen' => $perm->screen_key ?: ($meta['screen_key'] ?? null),
                'action' => $perm->action_key ?: ($meta['action_key'] ?? null),
            ];
        };

        $viewScreens = [];
        foreach ($permissionIds as $pid) {
            $perm = $perms->get($pid);
            if (! $perm) {
                continue;
            }
            $m = $resolveMeta($perm);
            if ($m['screen'] && $m['action'] === 'view') {
                $viewScreens[$m['screen']] = true;
            }
        }

        if ($targetUser) {
            foreach ($targetUser->roles()->with('permissions')->get() as $role) {
                foreach ($role->permissions as $rolePerm) {
                    $m = $resolveMeta($rolePerm);
                    if ($m['screen'] && $m['action'] === 'view') {
                        $viewScreens[$m['screen']] = true;
                    }
                }
            }
        }

        return array_values(array_filter($permissionIds, function ($pid) use ($perms, $resolveMeta, $viewScreens) {
            $perm = $perms->get($pid);
            if (! $perm) {
                return false;
            }
            $m = $resolveMeta($perm);
            if (! $m['screen'] || $m['action'] === 'view') {
                return true;
            }

            return isset($viewScreens[$m['screen']]);
        }));
    }

    private function resolveRoleScopeAndDomain(
        array $roleIds,
        ?string $requestedScope,
        ?string $requestedDomain,
        ?string $requestedUnitId,
        ?array $requestedStaffTypes,
        bool $roleDriven
    ): array {
        $primaryRole = ! empty($roleIds) ? AppRole::find($roleIds[0]) : null;
        $profile = $primaryRole ? (StaffConstants::ROLE_PROFILES[$primaryRole->role_code] ?? null) : null;

        $defaultScope = $primaryRole ? $primaryRole->effectiveScopeLevel() : ($profile['scope_level'] ?? 'self');
        $defaultTypes = $primaryRole ? $primaryRole->effectiveStaffTypes() : StaffConstants::normalizeStaffTypes(null, $profile['data_domain'] ?? 'all');

        $scopeLevel = ! empty($requestedScope) ? $requestedScope : $defaultScope;

        if ($scopeLevel === 'self') {
            return ['self', 'self', $requestedUnitId ?: null, []];
        }

        if ($requestedStaffTypes !== null && ! empty($requestedStaffTypes)) {
            $staffTypes = StaffConstants::normalizeStaffTypes($requestedStaffTypes);
        } elseif (! empty($requestedDomain) && ! $roleDriven) {
            $staffTypes = StaffConstants::normalizeStaffTypes(null, $requestedDomain);
        } else {
            $staffTypes = $defaultTypes;
        }

        $dataDomain = ($requestedDomain && ! $roleDriven)
            ? $requestedDomain
            : $this->deriveLegacyDomain($scopeLevel, $staffTypes);

        $scopeUnitId = in_array($scopeLevel, ['faculty', 'department'], true) ? ($requestedUnitId ?: null) : null;

        return [$scopeLevel, $dataDomain, $scopeUnitId, $staffTypes];
    }

    private function hasSuperAdminRoleId(array $roleIds): bool
    {
        return $this->hasRoleCodeInIds($roleIds, 'SUPER_ADMIN');
    }

    private function hasReservedAdminRoleId(array $roleIds): bool
    {
        if (empty($roleIds)) {
            return false;
        }

        $reservedCodes = array_merge(['SUPER_ADMIN'], AppUser::UNIVERSITY_ADMIN_ROLES);

        return AppRole::whereIn('role_id', $roleIds)
            ->whereIn('role_code', $reservedCodes)
            ->exists();
    }

    private function isPrivilegedSystemOrUniversityAdminRoleCode(?string $roleCode): bool
    {
        if ($roleCode === null || $roleCode === '') {
            return false;
        }

        $normalized = strtoupper(trim($roleCode));

        return $normalized === 'SUPER_ADMIN'
            || in_array($normalized, AppUser::UNIVERSITY_ADMIN_ROLES, true);
    }

    private function hasRoleCodeInIds(array $roleIds, string $roleCode): bool
    {
        if (empty($roleIds)) {
            return false;
        }

        return AppRole::whereIn('role_id', $roleIds)
            ->where('role_code', $roleCode)
            ->exists();
    }

    private function deriveLegacyDomain(string $scopeLevel, array $staffTypes): string
    {
        if ($scopeLevel === 'self' || empty($staffTypes)) {
            return 'self';
        }
        if (in_array('all', $staffTypes, true)) {
            return 'all';
        }
        if ($staffTypes === ['academic']) {
            return 'academic';
        }
        if ($staffTypes === ['administrative']) {
            return 'administrative';
        }

        return $staffTypes[0];
    }

    private function scopeLevelRank(?string $scopeLevel): int
    {
        return match ($scopeLevel) {
            'self' => 1,
            'department' => 2,
            'faculty' => 3,
            'university' => 4,
            'system' => 5,
            default => 0,
        };
    }

    private function assertActorCanManageTargetScope(
        AppUser $actor,
        string $targetScope,
        ?string $targetUnitId,
        array $targetStaffTypes,
        ?string $targetDomain = null,
        ?string $targetEmployeeId = null
    ): void {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($this->scopeLevelRank($targetScope) > $this->scopeLevelRank($actor->scope_level)) {
            abort(403, 'لا يمكنك منح مستوى نطاق إداري أوسع من نطاقك المصرح به.');
        }

        if (! empty($targetEmployeeId)) {
            $this->assertActorCanLinkEmployee($actor, $targetEmployeeId);
        }

        if ($actor->accessibleUnitIds() !== null) {
            if (in_array($targetScope, ['faculty', 'department'], true)) {
                if (empty($targetUnitId) || ! $actor->canAccessUnit($targetUnitId)) {
                    abort(403, 'لا يمكنك تعيين وحدة تنظيمية خارج نطاق وحدتك الإدارية.');
                }
            } elseif ($targetScope === 'self') {
                if (! empty($targetUnitId) && ! $actor->canAccessUnit($targetUnitId)) {
                    abort(403, 'لا يمكنك إدارة أو ربط حساب خدمة ذاتية خارج نطاق وحدتك الإدارية.');
                }
                if (empty($targetUnitId) && empty($targetEmployeeId)) {
                    abort(403, 'يجب ربط حساب الخدمة الذاتية بكادر أو وحدة تنظيمية ضمن نطاقك الإداري.');
                }
            }
        }

        if ($targetScope !== 'self') {
            $actorTypes = $actor->effectiveStaffTypes();
            if (! in_array('all', $actorTypes, true)) {
                if (in_array('all', $targetStaffTypes, true)) {
                    abort(403, 'لا يمكنك منح صلاحية على كافة فئات الكادر خارج نطاقك النوعي.');
                }
                foreach ($targetStaffTypes as $staffType) {
                    if (! in_array($staffType, $actorTypes, true)) {
                        abort(403, 'لا يمكنك منح فئات كادر خارج نطاقك النوعي المصرح به.');
                    }
                }
            }
        }

        if ($targetDomain !== null && $targetDomain !== 'self') {
            $actorDomain = $actor->data_domain ?? 'all';
            if ($actorDomain !== 'all') {
                $allowedDomains = match ($actorDomain) {
                    'academic' => ['academic', 'dispatched'],
                    'administrative' => ['administrative', 'contractor'],
                    'academic_and_contractor' => ['academic_and_contractor', 'academic', 'contractor', 'dispatched'],
                    'contractor' => ['contractor'],
                    'dispatched' => ['dispatched'],
                    'legal' => ['legal'],
                    default => [],
                };
                if (! in_array($targetDomain, $allowedDomains, true)) {
                    abort(403, 'لا يمكنك منح مجال بيانات أوسع من مجال بياناتك المصرح به.');
                }
            }
        }
    }

    private function assertActorCanLinkEmployee(AppUser $actor, string $employeeId): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $employee = Employee::find($employeeId);
        if (! $employee || ! $actor->canAccessEmployee($employee)) {
            abort(403, 'لا تملك صلاحية ربط الحساب بملف كادر خارج نطاق وحدتك الإدارية أو النوعي.');
        }
    }

    private function assertActorCanManageExistingUser(AppUser $actor, AppUser $target): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $target->loadMissing(['roles', 'employee']);
        $hasReservedRole = $target->roles->contains(
            fn (AppRole $r): bool => $this->isPrivilegedSystemOrUniversityAdminRoleCode($r->role_code)
        );

        if ($target->isSuperAdmin() || $target->isUniversityAdmin() || $hasReservedRole || $target->scope_level === 'system') {
            abort(403, 'إدارة حسابات الأدوار السيادية أو الجامعية العليا محصورة بمدير النظام فقط.');
        }

        if ($target->employee && ! $actor->canAccessEmployee($target->employee)) {
            abort(403, 'لا تملك صلاحية إدارة حساب موظف خارج نطاق وحدتك الإدارية أو النوعي.');
        }

        $targetStaffTypes = $target->effectiveStaffTypes();
        $this->assertActorCanManageTargetScope(
            $actor,
            (string) ($target->scope_level ?? 'self'),
            $target->scope_unit_id,
            $targetStaffTypes,
            $target->data_domain,
            $target->employee_id
        );
    }

    private function assertActorCanManageRole(AppUser $actor, AppRole $role): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($this->isPrivilegedSystemOrUniversityAdminRoleCode($role->role_code)) {
            abort(403, 'إدارة الأدوار الإدارية السيادية أو الجامعية العليا محصورة بمدير النظام فقط.');
        }

        $roleScope = $role->effectiveScopeLevel();
        $roleTypes = $role->effectiveStaffTypes();
        $this->assertActorCanManageTargetScope(
            $actor,
            $roleScope,
            null,
            $roleTypes,
            $this->deriveLegacyDomain($roleScope, $roleTypes)
        );

        $rolePermIds = $role->relationLoaded('permissions')
            ? $role->permissions->pluck('permission_id')->all()
            : $role->permissions()->pluck('app_permissions.permission_id')->all();
        $this->assertActorCanGrantPermissions($actor, $rolePermIds);
    }

    private function assertActorCanAssignRoles(AppUser $actor, array $roleIds): void
    {
        if ($actor->isSuperAdmin() || empty($roleIds)) {
            return;
        }

        $roles = AppRole::with('permissions')->whereIn('role_id', $roleIds)->get();
        foreach ($roles as $role) {
            $this->assertActorCanManageRole($actor, $role);
        }
    }

    private function assertActorCanGrantPermissions(AppUser $actor, array $permissionIds): void
    {
        if ($actor->isSuperAdmin() || empty($permissionIds)) {
            return;
        }

        $codes = AppPermission::whereIn('permission_id', $permissionIds)
            ->pluck('permission_code')
            ->all();

        foreach ($codes as $code) {
            if (! $actor->hasPermission($code)) {
                abort(403, 'لا يمكنك منح صلاحيات وظيفية تتجاوز الصلاحيات الممنوحة لحسابك.');
            }
        }
    }

    private function rotateSecurityTokensForUser(AppUser $user): void
    {
        $this->rotateSecurityTokensForUsers([$user->user_id]);
    }

    /**
     * @param  list<string>  $userIds
     */
    private function rotateSecurityTokensForUsers(array $userIds): void
    {
        $uniqueIds = array_values(array_unique(array_filter($userIds)));
        if (empty($uniqueIds)) {
            return;
        }

        ApiToken::whereIn('user_id', $uniqueIds)->delete();
        $currentLoggedId = (string) Session::get('logged_user_id');

        foreach ($uniqueIds as $uid) {
            $rotatedToken = bin2hex(random_bytes(32));
            AppUser::where('user_id', $uid)->update([
                'active_session_id' => hash('sha256', $rotatedToken),
            ]);
            AppUser::forgetAuthCache((string) $uid);
            if ((string) $uid === $currentLoggedId) {
                Session::put('logged_session_token', $rotatedToken);
            }
        }
    }
}
