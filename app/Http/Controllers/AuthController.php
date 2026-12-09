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
use App\Services\EncryptionAtRestService;
use App\Services\WorkflowService;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Session::has('logged_user_id')) {
            return $this->redirectToLanding();
        }

        $quickLoginOptions = [];
        if ($this->isQuickLoginEnabled()) {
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
        $request->merge([
            'username' => strtolower(trim((string) $request->input('username', ''))),
        ]);

        $validated = $request->validate([
            'full_name_ar' => 'required|string|min:4|max:200',
            'username' => 'required|string|min:3|max:50|alpha_dash|unique:app_users,username',
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers(), 'confirmed'],
            'staff_type' => 'nullable|in:academic,administrative,dual,hourly',
            'is_dual_role' => 'nullable|boolean',
            'job_classification' => 'nullable|in:academic,administrative,أكاديمي,إداري',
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

        $username = $validated['username'];
        if (AppUser::whereRaw('LOWER(username) = ?', [$username])->exists()) {
            return back()->withInput()->withErrors([
                'username' => 'اسم المستخدم هذا محجوز مسبقاً، يرجى اختيار اسم مستخدم آخر.',
            ]);
        }

        $empNumber = ! empty($validated['employee_number']) ? trim($validated['employee_number']) : null;
        $natId = ! empty($validated['national_id']) ? trim($validated['national_id']) : null;

        // منع ربط أي حساب عام مجهول بسجل موظف قائم أو كشف أسماء المستخدمين أو تعديل بياناته
        $matchedEmployee = null;
        if ($empNumber) {
            $empNumHash = EncryptionAtRestService::blindIndex($empNumber, 'pii');
            $matchedEmployee = Employee::where('employee_number', $empNumber)
                ->when($empNumHash, fn ($q) => $q->orWhere('national_id_hash', $empNumHash))
                ->first();
        }
        if (! $matchedEmployee && $natId) {
            $natHash = EncryptionAtRestService::blindIndex($natId, 'pii');
            $matchedEmployee = Employee::query()
                ->when($natHash, fn ($q) => $q->where('national_id_hash', $natHash))
                ->orWhere('employee_number', $natId)
                ->first();
        }

        if ($matchedEmployee) {
            AuditLogService::log('REGISTER_EXISTING_MATCH_BLOCKED', 'employees', $matchedEmployee->employee_id, null, [
                'attempted_username' => $username,
            ]);

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', 'تعذر إتمام التسجيل الذاتي بالبيانات المدخلة؛ إذا كان لديك سجل وظيفي قائم فيرجى التواصل مع إدارة النظام لتفعيل حسابك.');
        }

        DB::beginTransaction();
        try {
            $staffType = $validated['staff_type'] ?? 'academic';
            $isDual = $staffType === 'dual' || $request->boolean('is_dual_role');
            $today = now()->toDateString();

            $employee = Employee::create([
                'full_name_ar' => trim($validated['full_name_ar']),
                'employee_number' => $empNumber,
                'national_id' => $natId,
                'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
                'phone_number' => ! empty($validated['phone_number']) ? trim($validated['phone_number']) : null,
                'notes' => $isDual ? Employee::appendDualNoteText(null) : null,
                'approval_status' => 'pending',
                'is_active_record' => false,
            ]);

            // تطبيق Disjoint + Total ISA الإلزامي عند إنشاء الكادر
            if (in_array($staffType, ['academic', 'dual'], true)) {
                AcademicStaff::create([
                    'employee_id' => $employee->employee_id,
                    'academic_appointment_date' => $today,
                    'is_department_head' => false,
                ]);
            } elseif ($staffType === 'administrative') {
                AdministrativeStaff::create([
                    'employee_id' => $employee->employee_id,
                    'admin_appointment_date' => $today,
                    'contract_type' => 'دائم',
                ]);
            } elseif ($staffType === 'hourly') {
                HourlyContractor::create([
                    'employee_id' => $employee->employee_id,
                    'job_classification' => StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null),
                    'first_contract_date' => $today,
                    'contract_start_date' => $today,
                ]);
            }

            if (! empty($validated['organizational_unit_id'])) {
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
                    'notes' => 'طلب تسجيل ذاتي بانتظار مراجعة واعتماد إدارة النظام',
                ]);
            }

            $user = AppUser::create([
                'employee_id' => $employee->employee_id,
                'username' => $username,
                'password_hash' => Hash::make($validated['password']),
                'is_active' => false,
                'scope_level' => 'self',
                'data_domain' => 'self',
                'allowed_staff_types' => [],
                'scope_unit_id' => $validated['organizational_unit_id'] ?? null,
            ]);

            $selfRole = AppRole::where('role_code', 'EMPLOYEE_SELF')->first();
            if ($selfRole) {
                $user->roles()->attach($selfRole->role_id);
            }

            $hourlyClassification = $staffType === 'hourly'
                ? StaffConstants::normalizeHourlyClassification($validated['job_classification'] ?? null)
                : null;
            $authority = ($staffType === 'hourly' ? $hourlyClassification === 'academic' : in_array($staffType, ['academic', 'dual'], true))
                ? 'academic_affairs'
                : 'hr';

            WorkflowService::submitChangeRequest(
                $user,
                $employee,
                'personal_data',
                ['approval_status' => 'approved'],
                'employees',
                $employee->employee_id,
                ['approval_status' => 'pending'],
                'طلب اعتماد تسجيل ذاتي لكادر جديد بانتظار المراجعة والاعتماد',
                'accreditation',
                $authority,
                'web_portal'
            );

            AuditLogService::log('USER_REGISTER', 'app_users', $user->user_id, null, [
                'username' => $username,
                'full_name_ar' => $validated['full_name_ar'],
                'scope_level' => 'self',
                'is_active' => false,
            ]);

            DB::commit();

            return redirect()->route('login')->with('success', 'تم استلام طلب تسجيل حسابك بنجاح، وسيتم تفعيله بعد مراجعة واعتماد إدارة النظام.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Self-registration failed', ['exception' => $e->getMessage()]);

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', 'تعذر إتمام طلب إنشاء الحساب حالياً، يرجى التحقق من البيانات والمحاولة لاحقاً أو مراجعة إدارة النظام.');
        }
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $loginIdentifier = trim($request->username);
        $identifierHash = EncryptionAtRestService::blindIndex($loginIdentifier, 'pii');

        // الأولوية للمطابقة الحتمية باسم المستخدم الفريد، ثم للبحث عبر معرفات الموظف مع التحقق من كل مرشح عند التصادم
        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('is_active', true)
            ->whereRaw('LOWER(username) = LOWER(?)', [$loginIdentifier])
            ->first();

        if ($user && AppUser::verifyPasswordHash($request->password, $user->password_hash)) {
            if (Hash::needsRehash($user->password_hash)) {
                $user->forceFill(['password_hash' => Hash::make($request->password)])->save();
            }

            $this->establishUserSession($request, $user, 'LOGIN');

            return $this->redirectToLanding($user)->with('success', 'تم تسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
        }

        if (! $user) {
            $candidates = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
                ->join('employees', 'app_users.employee_id', '=', 'employees.employee_id')
                ->where('app_users.is_active', true)
                ->where(function ($query) use ($loginIdentifier, $identifierHash) {
                    $query->where('employees.employee_number', $loginIdentifier);
                    if ($identifierHash) {
                        $query->orWhere('employees.national_id_hash', $identifierHash)
                            ->orWhere('employees.phone_number_hash', $identifierHash);
                    }
                })
                ->select('app_users.*')
                ->orderBy('app_users.user_id')
                ->limit(10)
                ->get();

            foreach ($candidates as $candidate) {
                if (AppUser::verifyPasswordHash($request->password, $candidate->password_hash)) {
                    if (Hash::needsRehash($candidate->password_hash)) {
                        $candidate->forceFill(['password_hash' => Hash::make($request->password)])->save();
                    }

                    $this->establishUserSession($request, $candidate, 'LOGIN');

                    return $this->redirectToLanding($candidate)->with('success', 'تم تسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
                }
            }
        }

        AuditLogService::log('LOGIN_FAILED', 'app_users', null, null, [
            'attempted_username' => $request->username,
        ]);

        return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
    }

    private function isQuickLoginEnabled(): bool
    {
        return app()->environment(['local', 'testing'])
            && config('app.allow_quick_login') === true;
    }

    /**
     * دخول سريع مؤقت ببيئة التطوير/التجربة فقط (عند التفعيل الصريح) لاختبار الأدوار غير السيادية.
     */
    public function quickLogin(Request $request)
    {
        if (! $this->isQuickLoginEnabled()) {
            abort(404);
        }

        $validated = $request->validate([
            'target' => 'required|string|max:120',
        ]);

        $target = trim($validated['target']);
        $user = null;

        if (str_starts_with($target, 'user:')) {
            $userId = substr($target, 5);
            if (! Str::isUuid($userId)) {
                return back()->with('error', 'معرف الحساب المحدد غير صالح.');
            }

            $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->first();

            if ($user && $user->isSuperAdmin()) {
                abort(403, 'غير مسموح بالدخول السريع بحساب مدير النظام (SUPER_ADMIN).');
            }
        } elseif (str_starts_with($target, 'role:')) {
            $roleCode = strtoupper(trim(substr($target, 5)));
            if ($roleCode === 'SUPER_ADMIN') {
                abort(403, 'غير مسموح بالدخول السريع بدور مدير النظام (SUPER_ADMIN).');
            }

            $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
                ->where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('role_code', $roleCode))
                ->whereDoesntHave('roles', fn ($q) => $q->where('role_code', 'SUPER_ADMIN'))
                ->first();

            if (! $user) {
                $user = $this->provisionDemoUserForRole($roleCode);
            }
        }

        if (! $user || $user->isSuperAdmin()) {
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
        $previousTokenHash = $user->active_session_id;
        $request->session()->regenerate();
        $sessionToken = bin2hex(random_bytes(32));
        $sessionTokenHash = hash('sha256', $sessionToken);

        $enforceSingleSession = $user->enforcesSingleActiveSession();
        $updatePayload = [
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'last_user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
        ];
        if ($enforceSingleSession) {
            $updatePayload['active_session_id'] = $sessionTokenHash;
        }
        $user->update($updatePayload);

        if ($enforceSingleSession && $previousTokenHash && ! hash_equals($previousTokenHash, $sessionTokenHash)) {
            AuditLogService::log('SESSION_REPLACED', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'terminated_session_hash' => substr($previousTokenHash, 0, 12).'...',
                'new_ip' => $request->ip(),
            ]);
        }

        $user->loadMissing(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit']);

        $primaryRole = $user->roles->first();
        $permissions = $user->effectivePermissions();

        Session::put([
            'logged_user_id' => $user->user_id,
            'logged_session_token' => $enforceSingleSession ? $sessionToken : null,
            'logged_session_issued_at' => (int) round(microtime(true) * 1000),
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
            if ($roleCode === 'SUPER_ADMIN') {
                continue;
            }

            $role = $roles->get($roleCode);
            $roleTitle = $role?->role_name ?? $roleCode;
            $matchingUsers = $activeUsers->filter(
                fn (AppUser $u): bool => ! $u->isSuperAdmin() && $u->roles->contains('role_code', $roleCode)
            );

            if ($matchingUsers->isEmpty()) {
                $options[] = [
                    'value' => "role:{$roleCode}",
                    'label' => "{$roleTitle} — [إنشاء حساب تجربة تلقائي]",
                    'group' => 'أدوار جاهزة للتجربة',
                ];

                continue;
            }

            foreach ($matchingUsers as $u) {
                if (isset($seenUserIds[$u->user_id]) || $u->isSuperAdmin()) {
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
        if ($roleCode === 'SUPER_ADMIN') {
            return null;
        }

        $profile = StaffConstants::ROLE_PROFILES[$roleCode] ?? null;
        $role = AppRole::where('role_code', $roleCode)->first();
        if (! $profile || ! $role) {
            return null;
        }

        $unitId = null;
        if (! empty($profile['requires_unit'])) {
            $unitId = OrganizationalUnit::ofType(['faculty', 'college'])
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
            'password_hash' => Hash::make(bin2hex(random_bytes(16))),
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
        $sessionToken = Session::get('logged_session_token');

        if ($userId) {
            if ($sessionToken) {
                AppUser::where('user_id', $userId)
                    ->where('active_session_id', hash('sha256', (string) $sessionToken))
                    ->update(['active_session_id' => null]);
            }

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

        AppUser::clearSessionState();
        Session::flush();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'تم تسجيل الخروج بنجاح.');
    }
}
