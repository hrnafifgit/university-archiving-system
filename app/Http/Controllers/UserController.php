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

        $roles = AppRole::with('permissions')->get();
        $permissions = AppPermission::orderBy('screen_name')->orderBy('operation_name')->get();
        $units = OrganizationalUnit::whereIn('unit_type', ['faculty', 'college', 'center', 'administration', 'department'])
            ->orderBy('unit_name_ar')
            ->get();
        $employees = Employee::where('is_active_record', true)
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
            'units',
            'employees',
            'stats'
        ));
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
            'employee_id' => 'nullable|exists:employees,employee_id|unique:app_users,employee_id',
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        [$scopeLevel, $dataDomain, $scopeUnitId] = $this->resolveRoleScopeAndDomain(
            $roleIds,
            $validated['scope_level'] ?? null,
            $validated['data_domain'] ?? null,
            $validated['scope_unit_id'] ?? null,
            $request->boolean('role_driven')
        );

        if (in_array($scopeLevel, ['faculty', 'department'], true) && empty($scopeUnitId)) {
            return back()->withInput()->withErrors([
                'scope_unit_id' => 'يجب تحديد الكلية أو الوحدة التنظيمية لهذا الدور.',
            ]);
        }

        DB::beginTransaction();
        try {
            $user = AppUser::create([
                'username' => trim($validated['username']),
                'password_hash' => Hash::make($validated['password']),
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $user->roles()->sync($roleIds);
            $user->directPermissions()->sync($validated['direct_permission_ids'] ?? []);

            AuditLogService::log('CREATE_APP_USER', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'scope_level' => $user->scope_level,
                'data_domain' => $user->data_domain,
                'roles' => $roleIds,
                'direct_permissions' => $validated['direct_permission_ids'] ?? [],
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
            'employee_id' => "nullable|exists:employees,employee_id|unique:app_users,employee_id,{$user->user_id},user_id",
            'direct_permission_ids' => 'nullable|array',
            'direct_permission_ids.*' => 'exists:app_permissions,permission_id',
            'is_active' => 'nullable|boolean',
        ]);

        $roleIds = ! empty($validated['role_id'])
            ? [$validated['role_id']]
            : array_values($validated['role_ids'] ?? []);

        [$scopeLevel, $dataDomain, $scopeUnitId] = $this->resolveRoleScopeAndDomain(
            $roleIds,
            $validated['scope_level'] ?? null,
            $validated['data_domain'] ?? null,
            $validated['scope_unit_id'] ?? null,
            $request->boolean('role_driven')
        );

        if (in_array($scopeLevel, ['faculty', 'department'], true) && empty($scopeUnitId)) {
            return back()->withInput()->withErrors([
                'scope_unit_id' => 'يجب تحديد الكلية أو الوحدة التنظيمية لهذا الدور.',
            ]);
        }

        DB::beginTransaction();
        try {
            $data = [
                'username' => trim($validated['username']),
                'scope_level' => $scopeLevel,
                'scope_unit_id' => $scopeUnitId,
                'data_domain' => $dataDomain,
                'employee_id' => $validated['employee_id'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ];

            if ($request->filled('password')) {
                $data['password_hash'] = Hash::make($validated['password']);
            }

            $user->update($data);
            $user->roles()->sync($roleIds);
            if ($request->has('direct_permission_ids') || $request->boolean('sync_direct_permissions')) {
                $user->directPermissions()->sync($validated['direct_permission_ids'] ?? []);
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
        ]);

        $permissionIds = $validated['permissions'] ?? [];
        $user->directPermissions()->sync($permissionIds);

        AuditLogService::log('UPDATE_USER_DIRECT_PERMISSIONS', 'user_permissions', $user->user_id, null, [
            'username' => $user->username,
            'direct_permissions_count' => count($permissionIds),
        ]);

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
        ]);

        $role = AppRole::findOrFail($validated['role_id']);
        $permissionIds = $validated['permissions'] ?? [];

        $role->permissions()->sync($permissionIds);

        AuditLogService::log('UPDATE_ROLE_PERMISSIONS', 'app_roles', $role->role_id, null, [
            'role_code' => $role->role_code,
            'permissions_count' => count($permissionIds),
        ]);

        return back()->with('success', "تم تحديث مصفوفة الصلاحيات للدور [{$role->role_name}] بنجاح.");
    }

    /**
     * اشتقاق النطاق ومجال البيانات تلقائياً من الدور المعتمد في StaffConstants::ROLE_PROFILES.
     *
     * @return array{0: string, 1: string, 2: ?string}
     */
    private function resolveRoleScopeAndDomain(
        array $roleIds,
        ?string $requestedScope,
        ?string $requestedDomain,
        ?string $requestedUnitId,
        bool $roleDriven
    ): array {
        $primaryRole = ! empty($roleIds) ? AppRole::find($roleIds[0]) : null;
        $profile = $primaryRole ? (StaffConstants::ROLE_PROFILES[$primaryRole->role_code] ?? null) : null;

        if ($profile && ($roleDriven || empty($requestedScope))) {
            $scopeLevel = $profile['scope_level'];
            $dataDomain = $profile['data_domain'];
            $scopeUnitId = $profile['requires_unit'] ? ($requestedUnitId ?: null) : null;

            return [$scopeLevel, $dataDomain, $scopeUnitId];
        }

        $scopeLevel = $requestedScope ?: ($profile['scope_level'] ?? 'self');
        $dataDomain = $requestedDomain ?: ($profile['data_domain'] ?? 'all');
        $scopeUnitId = in_array($scopeLevel, ['faculty', 'department'], true) ? ($requestedUnitId ?: null) : null;

        return [$scopeLevel, $dataDomain, $scopeUnitId];
    }
}
