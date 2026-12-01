<?php

namespace App\Http\Controllers;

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

        $units = OrganizationalUnit::whereIn('unit_type', ['faculty', 'college', 'center', 'administration', 'department'])
            ->orderBy('unit_name_ar')
            ->get();
        $employees = Employee::approvedOnly()
            ->where('is_active_record', true)
            ->orderBy('full_name_ar')
            ->get(['employee_id', 'full_name_ar', 'employee_number']);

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
            'employees',
            'stats'
        ));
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
            'username' => 'required|string|max:100|unique:app_users,username',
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
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->hasSuperAdminRoleId($roleIds);
        $hasSelfRole = $this->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');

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

        $selfRoleModel = $hasSelfRole && ! $hasSuperRole ? AppRole::where('role_code', 'EMPLOYEE_SELF')->first() : null;
        $directPermissionIds = $hasSuperRole
            ? ($validated['direct_permission_ids'] ?? [])
            : $this->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], $selfRoleModel);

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

            return back()->with('error', 'حدث خطأ أثناء إنشاء الحساب: '.$e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $user = AppUser::findOrFail($id);

        $validated = $request->validate([
            'username' => "required|string|max:100|unique:app_users,username,{$user->user_id},user_id",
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
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        $hasSuperRole = $this->hasSuperAdminRoleId($roleIds);
        $hasSelfRole = $this->hasRoleCodeInIds($roleIds, 'EMPLOYEE_SELF');
        $isActive = $request->boolean('is_active', true);

        if ($user->username === 'admin') {
            if (! $isActive) {
                return back()->withInput()->with('error', 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
            }
            if (! $hasSuperRole) {
                return back()->withInput()->withErrors([
                    'role_ids' => 'لا يمكن إزالة دور مدير النظام (SUPER_ADMIN) عن الحساب الرئيسي admin.',
                ]);
            }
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

        DB::beginTransaction();
        try {
            $data = [
                'username' => trim($validated['username']),
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'allowed_staff_types' => $allowedStaffTypes,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $isActive,
            ];

            if ($request->filled('password')) {
                $data['password_hash'] = Hash::make($validated['password']);
            }

            $user->update($data);
            $user->roles()->sync($roleIds);
            $freshUser = $user->fresh('roles');

            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $directPermissionIds = $hasSuperRole
                    ? ($validated['direct_permission_ids'] ?? [])
                    : $this->filterOutSystemOnlyPermissions($validated['direct_permission_ids'] ?? [], null, $freshUser);
                $user->directPermissions()->sync($directPermissionIds);
            } elseif (! $hasSuperRole) {
                $existingDirectIds = $user->directPermissions()->pluck('app_permissions.permission_id')->all();
                if (! empty($existingDirectIds)) {
                    $cleanedIds = $this->filterOutSystemOnlyPermissions($existingDirectIds, null, $freshUser);
                    if (count($cleanedIds) !== count($existingDirectIds)) {
                        $user->directPermissions()->sync($cleanedIds);
                    }
                }
            }

            AuditLogService::log('UPDATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
            ]);

            DB::commit();

            return back()->with('success', "تم تحديث حساب المستخدم [{$user->username}] بنجاح.");
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'حدث خطأ أثناء تعديل الحساب: '.$e->getMessage());
        }
    }

    /**
     * تحديث الصلاحيات الاستثنائية الممنوحة مباشرة للمستخدم (صلاحية_استثنائية — منح إضافي فقط).
     */
    public function updateDirectPermissions(Request $request, $id)
    {
        $user = AppUser::findOrFail($id);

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
            if ($user->username === 'admin' && $newScope !== 'system') {
                return back()->withInput()->with('error', 'لا يمكن خفض النطاق الإداري لحساب المدير العام الأساسي عن مستوى النظام.');
            }
            if ($newScope === 'system' && ! $user->hasRole('SUPER_ADMIN')) {
                return back()->withInput()->with('error', 'نطاق إدارة النظام الشاملة محصور بدور مدير النظام (SUPER_ADMIN) فقط.');
            }
            $newUnit = in_array($newScope, ['faculty', 'department'], true)
                ? ($validated['scope_unit_id'] ?? $user->scope_unit_id)
                : null;

            if (in_array($newScope, ['faculty', 'department'], true) && empty($newUnit)) {
                return back()->withInput()->with('error', 'يجب تحديد الوحدة التنظيمية (الكلية/القسم) لهذا النطاق المكاني.');
            }

            $staffTypes = $newScope === 'self'
                ? []
                : StaffConstants::normalizeStaffTypes($validated['allowed_staff_types'] ?? ['all']);

            $user->update([
                'scope_level' => $newScope,
                'scope_unit_id' => $newUnit,
                'allowed_staff_types' => $staffTypes,
                'data_domain' => $this->deriveLegacyDomain($newScope, $staffTypes),
            ]);
        }

        $permissionIds = $this->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], null, $user);
        $user->directPermissions()->sync($permissionIds);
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

        if ($user->username === 'admin') {
            return back()->with('error', 'لا يمكن تعطيل حساب المدير العام الأساسي للمنظومة.');
        }

        if ($user->user_id === Session::get('logged_user_id')) {
            return back()->with('error', 'لا يمكنك تعطيل حسابك الحالي أثناء تسجيل الدخول به.');
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        AuditLogService::log('TOGGLE_USER_STATUS', 'app_users', $user->user_id, null, ['is_active' => $user->is_active]);

        $statusText = $user->is_active ? 'تفعيل' : 'تعطيل';

        return back()->with('success', "تم {$statusText} حساب المستخدم [{$user->username}] بنجاح.");
    }

    public function destroy($id)
    {
        $user = AppUser::findOrFail($id);

        if ($user->username === 'admin') {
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
            $user->roles()->detach();
            $user->directPermissions()->detach();
            $user->delete();

            AuditLogService::log('DELETE_APP_USER', 'app_users', $id, null, ['deleted_username' => $username]);

            DB::commit();

            return back()->with('success', "تم حذف حساب المستخدم [{$username}] بنجاح.");
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'حدث خطأ أثناء حذف الحساب: '.$e->getMessage());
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

        $role = AppRole::findOrFail($validated['role_id']);
        $permissionIds = $this->filterOutSystemOnlyPermissions($validated['permissions'] ?? [], $role);

        $role->permissions()->sync($permissionIds);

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

            $role->update([
                'default_scope_level' => $scopeLevel,
                'allowed_staff_types' => $staffTypes,
            ]);

            // عدم طمس النطاقات الفردية (مثل نطاق القسم لرئيس قسم) إلا عند طلب المزامنة صراحة
            if ($request->boolean('apply_scope_to_users')) {
                $roleUsers = $role->users()->withCount('roles')->get();
                foreach ($roleUsers as $rUser) {
                    if ((int) $rUser->roles_count > 1) {
                        continue;
                    }
                    $userUpdates = [
                        'scope_level' => $scopeLevel,
                        'allowed_staff_types' => $staffTypes,
                        'data_domain' => $legacyDomain,
                    ];
                    if (! in_array($scopeLevel, ['faculty', 'department'], true)) {
                        $userUpdates['scope_unit_id'] = null;
                    }
                    $rUser->update($userUpdates);
                }
            }
        }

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
        $validated = $request->validate([
            'role_name' => 'required|string|max:100|unique:app_roles,role_name',
            'role_code' => 'required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code',
            'description' => 'nullable|string|max:500',
            'copy_from_role_id' => 'nullable|exists:app_roles,role_id',
        ], [
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $roleCode = strtoupper(trim($validated['role_code']));
        if (AppRole::where('role_code', $roleCode)->exists()) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
                ->withInput()
                ->withErrors(['role_code' => 'رمز الدور مستخدم مسبقاً.']);
        }

        DB::beginTransaction();
        try {
            $role = AppRole::create([
                'role_name' => trim($validated['role_name']),
                'role_code' => $roleCode,
                'description' => $validated['description'] ? trim($validated['description']) : null,
            ]);

            if (! empty($validated['copy_from_role_id'])) {
                $sourceRole = AppRole::with('permissions')->find($validated['copy_from_role_id']);
                if ($sourceRole) {
                    $copyIds = $this->filterOutSystemOnlyPermissions(
                        $sourceRole->permissions->pluck('permission_id')->all()
                    );
                    $role->permissions()->sync($copyIds);
                }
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

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles'])
                ->with('error', 'حدث خطأ أثناء إنشاء الدور: '.$e->getMessage());
        }
    }

    public function updateRole(Request $request, string $roleId)
    {
        $role = AppRole::findOrFail($roleId);

        $validated = $request->validate([
            'role_name' => "required|string|max:100|unique:app_roles,role_name,{$role->role_id},role_id",
            'role_code' => "required|string|max:50|regex:/^[A-Za-z0-9_]+$/|unique:app_roles,role_code,{$role->role_id},role_id",
            'description' => 'nullable|string|max:500',
        ], [
            'role_code.regex' => 'رمز الدور يجب أن يحتوي على أحرف إنجليزية وأرقام وشرطة سفلية (_) فقط.',
        ]);

        $newCode = strtoupper(trim($validated['role_code']));
        if (array_key_exists($role->role_code, StaffConstants::ROLE_PROFILES) && $newCode !== $role->role_code) {
            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $role->role_id])
                ->with('error', "لا يمكن تغيير رمز الدور الأساسي للنظام ({$role->role_code}).");
        }

        $role->update([
            'role_name' => trim($validated['role_name']),
            'role_code' => $newCode,
            'description' => $validated['description'] ? trim($validated['description']) : null,
        ]);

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
        $role = AppRole::withCount('users')->findOrFail($roleId);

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

            return redirect()
                ->route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $roleId])
                ->with('error', 'حدث خطأ أثناء حذف الدور: '.$e->getMessage());
        }
    }

    /**
     * اشتقاق النطاق المكاني والنوعي (متعدد الفئات) مع التوافق مع الأدوار المحددة في قاعدة البيانات وStaffConstants.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: list<string>}
     */
    private function filterOutSystemOnlyPermissions(array $permissionIds, ?AppRole $role = null, ?AppUser $targetUser = null): array
    {
        $systemOnlyIds = AppPermission::where(function ($q) {
            $q->whereIn('screen_key', StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS);
            foreach (StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS as $prefix) {
                $q->orWhere('permission_code', 'like', $prefix.'.%');
            }
        })->pluck('permission_id')->all();

        $filtered = array_values(array_diff($permissionIds, $systemOnlyIds));

        $isSelfTarget = ($role && $role->role_code === 'EMPLOYEE_SELF')
            || ($targetUser && $targetUser->isSelfOnly());
        if ($isSelfTarget) {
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
            return ['self', 'self', null, []];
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
}
