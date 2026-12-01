<?php

namespace App\Http\Controllers;

use App\Models\AcademicStaff;
use App\Models\AdministrativeStaff;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\JobPosition;
use App\Models\OrganizationalUnit;
use App\Services\AuditLogService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Session::has('logged_user_id')) {
            return $this->redirectToLanding();
        }

        $quickLoginOptions = [];
        if (! app()->isProduction()) {
            $quickLoginOptions = $this->buildQuickLoginOptions();
        }

        return view('auth.login', compact('quickLoginOptions'));
    }

    public function showRegister()
    {
        if (Session::has('logged_user_id')) {
            return $this->redirectToLanding();
        }

        $units = OrganizationalUnit::where('is_active', true)
            ->orderBy('unit_name_ar')
            ->get();

        return view('auth.register', compact('units'));
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'full_name_ar' => 'required|string|min:4|max:200',
            'username' => 'required|string|min:3|max:50|alpha_dash|unique:app_users,username',
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
            'staff_type' => 'nullable|in:academic,administrative,dual,hourly',
            'national_id' => 'nullable|string|max:50',
            'employee_number' => 'nullable|string|max:50',
            'phone_number' => 'nullable|string|max:40',
            'gender' => 'required|in:male,female,M,F,ذكر,أنثى',
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
        ], [
            'username.unique' => 'اسم المستخدم هذا محجوز مسبقاً، يرجى اختيار اسم مستخدم آخر.',
            'username.alpha_dash' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام وشرطات فقط بدون مسافات.',
            'password.min' => 'يجب ألا تقل كلمة المرور عن 8 خانات وتضم أحرفاً وأرقاماً لضمان الحماية.',
            'password.confirmed' => 'تأكيد كلمة المرور غير متطابق مع كلمة المرور المدخلة.',
            'full_name_ar.required' => 'الاسم الكامل الرباعي مطلوب للتحقق من هوية الكادر.',
        ]);

        DB::beginTransaction();
        try {
            $employee = null;
            $empNumber = !empty($validated['employee_number']) ? trim($validated['employee_number']) : null;
            $natId = !empty($validated['national_id']) ? trim($validated['national_id']) : null;

            if ($empNumber) {
                $employee = Employee::where('employee_number', $empNumber)
                    ->orWhere('national_id', $empNumber)
                    ->first();
            }
            if (!$employee && $natId) {
                $employee = Employee::where('national_id', $natId)
                    ->orWhere('employee_number', $natId)
                    ->first();
            }

            if ($employee) {
                $existingUser = AppUser::where('employee_id', $employee->employee_id)->first();
                if ($existingUser) {
                    DB::rollBack();
                    return back()->withInput()->with('error', 'هذا السجل الوظيفي مرتبط بحساب مسجل مسبقاً باسم المستخدم (' . $existingUser->username . '). يرجى تسجيل الدخول أو التواصل مع إدارة النظام.');
                }

                if (empty($employee->phone_number) && !empty($validated['phone_number'])) {
                    $employee->update(['phone_number' => trim($validated['phone_number'])]);
                }
            } else {
                $staffType = $validated['staff_type'] ?? 'academic';
                $today = now()->toDateString();

                $employee = Employee::create([
                    'full_name_ar' => trim($validated['full_name_ar']),
                    'employee_number' => $empNumber,
                    'national_id' => $natId,
                    'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
                    'phone_number' => !empty($validated['phone_number']) ? trim($validated['phone_number']) : null,
                    'is_active_record' => true,
                ]);

                // تطبيق Total ISA الإلزامي عند إنشاء الكادر
                if (in_array($staffType, ['academic', 'dual'], true)) {
                    AcademicStaff::create([
                        'employee_id' => $employee->employee_id,
                        'academic_appointment_date' => $today,
                        'is_department_head' => false,
                    ]);
                }
                if (in_array($staffType, ['administrative', 'dual'], true)) {
                    AdministrativeStaff::create([
                        'employee_id' => $employee->employee_id,
                        'admin_appointment_date' => $today,
                        'contract_type' => 'دائم',
                    ]);
                }
                if ($staffType === 'hourly') {
                    HourlyContractor::create([
                        'employee_id' => $employee->employee_id,
                        'first_contract_date' => $today,
                        'contract_start_date' => $today,
                    ]);
                }

                if (!empty($validated['organizational_unit_id'])) {
                    EmployeeUnitAssignment::create([
                        'employee_id' => $employee->employee_id,
                        'organizational_unit_id' => $validated['organizational_unit_id'],
                        'start_date' => $today,
                        'is_primary_unit' => true,
                    ]);
                }

                $activeStatus = EmploymentStatus::where('is_active_status', true)->first()
                    ?? EmploymentStatus::first();
                $defaultPos = JobPosition::where('position_code', 'PERMANENT')->first()
                    ?? JobPosition::first();

                if ($activeStatus) {
                    EmploymentRecord::create([
                        'employee_id' => $employee->employee_id,
                        'employment_status_id' => $activeStatus->employment_status_id,
                        'job_position_id' => $defaultPos?->job_position_id,
                        'start_date' => $today,
                        'is_primary' => true,
                        'notes' => 'تم إنشاء السجل آلياً عبر بوابة التسجيل الذاتي لمنتسبي الجامعة',
                    ]);
                }
            }

            $username = strtolower(trim($validated['username']));
            $user = AppUser::create([
                'employee_id' => $employee->employee_id,
                'username' => $username,
                'password_hash' => Hash::make($validated['password']),
                'is_active' => true,
                'scope_level' => 'self',
                'data_domain' => 'self',
                'allowed_staff_types' => [],
                'scope_unit_id' => $validated['organizational_unit_id'] ?? null,
            ]);

            $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->first();
            if ($selfRole) {
                $user->roles()->attach($selfRole->role_id);
            }

            AuditLogService::log('USER_REGISTER', 'app_users', $user->user_id, null, [
                'username' => $username,
                'full_name_ar' => $validated['full_name_ar'],
                'scope_level' => 'self',
            ]);

            DB::commit();

            return redirect()->route('login')->with('success', 'تهانينا! تم إنشاء حسابك بنجاح في منظومة جامعة إب، يمكنك الآن تسجيل الدخول مباشرة.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'حدث خطأ أثناء إنشاء الحساب: ' . $e->getMessage());
        }
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $loginIdentifier = trim($request->username);

        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->leftJoin('employees', 'app_users.employee_id', '=', 'employees.employee_id')
            ->where('app_users.is_active', true)
            ->where(function ($query) use ($loginIdentifier) {
                $query->whereRaw('LOWER(app_users.username) = LOWER(?)', [$loginIdentifier])
                    ->orWhere('employees.employee_number', $loginIdentifier)
                    ->orWhere('employees.national_id', $loginIdentifier)
                    ->orWhere('employees.phone_number', $loginIdentifier);
            })
            ->select('app_users.*')
            ->first();

        if ($user && Hash::check($request->password, $user->password_hash)) {
            $this->establishUserSession($request, $user, 'LOGIN');

            return $this->redirectToLanding($user)->with('success', 'تم تسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
        }

        AuditLogService::log('LOGIN_FAILED', 'app_users', null, null, [
            'attempted_username' => $request->username,
        ]);

        return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
    }

    /**
     * دخول سريع مؤقت ببيئة التطوير/التجربة فقط لاختبار كافة الأدوار بدون كتابة يدوية.
     */
    public function quickLogin(Request $request)
    {
        if (app()->isProduction()) {
            abort(404);
        }

        $validated = $request->validate([
            'target' => 'required|string|max:120',
        ]);

        $target = trim($validated['target']);
        $user = null;

        if (str_starts_with($target, 'user:')) {
            $userId = substr($target, 5);
            $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->first();
        } elseif (str_starts_with($target, 'role:')) {
            $roleCode = substr($target, 5);
            $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
                ->where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('role_code', $roleCode))
                ->first();

            if (! $user) {
                $user = $this->provisionDemoUserForRole($roleCode);
            }
        }

        if (! $user) {
            return back()->with('error', 'تعذر العثور على حساب نشط للدور المحدد.');
        }

        $this->establishUserSession($request, $user, 'QUICK_ROLE_LOGIN');

        return $this->redirectToLanding($user)->with('success', "تم الدخول التجريبي بدور [{$user->roles->first()?->role_name}] ({$user->username}).");
    }

    private function redirectToLanding(?AppUser $user = null)
    {
        if ($user) {
            return redirect($user->defaultLandingRoute());
        }

        return redirect()->route('dashboard');
    }

    private function establishUserSession(Request $request, AppUser $user, string $auditAction = 'LOGIN'): void
    {
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);
        $user->loadMissing(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit']);

        $primaryRole = $user->roles->first();
        $permissions = $user->effectivePermissions();

        Session::put([
            'logged_user_id' => $user->user_id,
            'logged_username' => $user->username,
            'logged_role_name' => $primaryRole?->role_name ?? 'مستخدم نظام',
            'logged_role_code' => $primaryRole?->role_code ?? 'EMPLOYEE_SELF',
            'logged_role_codes' => $user->roles->pluck('role_code')->values()->all(),
            'logged_is_super_admin' => $user->isSuperAdmin(),
            'logged_is_self' => $user->isSelfOnly(),
            'logged_scope_level' => $user->scope_level ?? 'self',
            'logged_scope_unit_id' => $user->scope_unit_id,
            'logged_employee_id' => $user->employee_id,
            'logged_permissions' => $permissions,
        ]);

        AuditLogService::log($auditAction, 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'role' => $primaryRole?->role_name ?? 'مستخدم نظام',
            'scope' => $user->scope_level ?? 'self',
        ]);
    }

    /**
     * @return array<int, array{value: string, label: string, group: string}>
     */
    private function buildQuickLoginOptions(): array
    {
        $roles = AppRole::orderBy('role_name')->get()->keyBy('role_code');
        $activeUsers = AppUser::with(['roles', 'scopeUnit', 'employee'])
            ->where('is_active', true)
            ->orderBy('username')
            ->get();

        $options = [];
        $seenUserIds = [];

        foreach (StaffConstants::ROLE_PROFILES as $roleCode => $profile) {
            $role = $roles->get($roleCode);
            $roleTitle = $role?->role_name ?? $roleCode;
            $matchingUsers = $activeUsers->filter(fn ($u) => $u->roles->contains('role_code', $roleCode));

            if ($matchingUsers->isEmpty()) {
                $options[] = [
                    'value' => "role:{$roleCode}",
                    'label' => "{$roleTitle} — [إنشاء حساب تجربة تلقائي]",
                    'group' => 'أدوار جاهزة للتجربة',
                ];
                continue;
            }

            foreach ($matchingUsers as $u) {
                if (isset($seenUserIds[$u->user_id])) {
                    continue;
                }
                $seenUserIds[$u->user_id] = true;
                $unitLabel = $u->scopeUnit?->unit_name_ar;
                $suffix = $unitLabel ? " — {$unitLabel}" : '';
                $options[] = [
                    'value' => "user:{$u->user_id}",
                    'label' => "{$roleTitle} ({$u->username}){$suffix}",
                    'group' => 'الحسابات النشطة حسب الدور',
                ];
            }
        }

        return $options;
    }

    private function provisionDemoUserForRole(string $roleCode): ?AppUser
    {
        $profile = StaffConstants::ROLE_PROFILES[$roleCode] ?? null;
        $role = AppRole::where('role_code', $roleCode)->first();
        if (! $profile || ! $role) {
            return null;
        }

        $unitId = null;
        if (! empty($profile['requires_unit'])) {
            $unitId = OrganizationalUnit::whereIn('unit_type', ['faculty', 'college'])
                ->where('is_active', true)
                ->orderBy('unit_name_ar')
                ->value('organizational_unit_id')
                ?? OrganizationalUnit::where('is_active', true)->value('organizational_unit_id');
        }

        $empId = null;
        if (! empty($profile['requires_employee'])) {
            $empId = Employee::where('is_active_record', true)
                ->whereDoesntHave('userAccount')
                ->value('employee_id');
        }

        $baseUsername = 'demo_'.strtolower($roleCode);
        $username = $baseUsername;
        $counter = 1;
        while (AppUser::where('username', $username)->exists()) {
            $username = "{$baseUsername}_{$counter}";
            $counter++;
        }

        $user = AppUser::create([
            'username' => $username,
            'password_hash' => Hash::make('Uas@2026'),
            'is_active' => true,
            'scope_level' => $profile['scope_level'],
            'scope_unit_id' => $unitId,
            'data_domain' => $profile['data_domain'],
            'employee_id' => $empId,
        ]);
        $user->roles()->sync([$role->role_id]);

        return $user->load(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit']);
    }

    public function logout(Request $request)
    {
        $userId = Session::get('logged_user_id');
        $username = Session::get('logged_username');

        if ($userId) {
            AuditLogService::log('LOGOUT', 'app_users', $userId, null, [
                'username' => $username,
            ]);
        }

        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT set_config('app.current_user_id', '', false)");
            }
        } catch (\Throwable $e) {
            // ignore
        }

        Session::forget([
            'logged_user_id',
            'logged_username',
            'logged_role_name',
            'logged_role_code',
            'logged_role_codes',
            'logged_is_super_admin',
            'logged_is_self',
            'logged_scope_level',
            'logged_scope_unit_id',
            'logged_employee_id',
            'logged_permissions',
        ]);
        Session::flush();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'تم تسجيل الخروج بنجاح.');
    }
}
