<?php

namespace App\Http\Controllers;

use App\Events\Realtime\UserSecurityStateChanged;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\JobPosition;
use App\Models\OrganizationalUnit;
use App\Services\AuditLogService;
use App\Services\EncryptionAtRestService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use App\Support\TotpAuthenticator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
            $matchedEmployee = Employee::where('employee_number', $empNumber)->first();
        }
        if (! $matchedEmployee && $natId) {
            $natIdMatches = Employee::whereNotNull('national_id')
                ->get(['employee_id', 'national_id'])
                ->first(fn (Employee $emp): bool => hash_equals((string) ($emp->national_id ?? ''), $natId));
            $matchedEmployee = $natIdMatches;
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

            $activeStatus = EmploymentStatus::defaultActive();
            $defaultPos = JobPosition::where('position_name_ar', 'مثبت')->first()
                ?? JobPosition::first();

            $user = AppUser::create([
                'employee_id' => null,
                'username' => $username,
                'password_hash' => Hash::make($validated['password']),
                'is_active' => false,
                'scope_level' => 'self',
                'data_domain' => 'self',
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

            $deferredPayload = array_filter([
                'full_name_ar' => trim($validated['full_name_ar']),
                'employee_number' => $empNumber,
                'national_id' => $natId,
                'gender' => StaffConstants::normalizeGender($validated['gender']) ?? StaffConstants::GENDER_MALE,
                'phone_number' => ! empty($validated['phone_number']) ? trim($validated['phone_number']) : null,
                'notes' => $isDual ? Employee::appendDualNoteText(null) : null,
                'staff_type' => $staffType,
                'is_dual_role' => $isDual,
                'job_classification' => $hourlyClassification,
                'organizational_unit_id' => $validated['organizational_unit_id'] ?? null,
                'employment_status_id' => $activeStatus?->employment_status_id,
                'job_position_id' => $defaultPos?->job_position_id,
                'start_date' => $today,
                'contract_start_date' => $staffType === 'hourly' ? $today : null,
                'contract_end_date' => $staffType === 'hourly' ? $today : null,
                '_activate_user_id' => $user->user_id,
            ], fn ($v) => $v !== null && $v !== '');

            WorkflowService::submitChangeRequest(
                $user,
                null,
                'personal_data',
                $deferredPayload,
                'employees',
                null,
                null,
                'طلب اعتماد تسجيل ذاتي لكادر جديد بانتظار المراجعة والاعتماد: '.trim($validated['full_name_ar']),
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
            ->whereRaw('LOWER(username) = LOWER(?)', [$loginIdentifier])
            ->first();

        if ($user) {
            if (! $user->canAuthenticate()) {
                AuditLogService::log(
                    'LOGIN_FAILED',
                    'app_users',
                    $user->user_id,
                    null,
                    [
                        'attempted_username' => $request->username,
                        'reason' => 'inactive',
                    ],
                    'failure',
                    $user->user_id
                );

                return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
            }

            if ($user->isLocked()) {
                $minutesRemaining = max(1, (int) now()->diffInMinutes($user->locked_until, false));
                AuditLogService::log(
                    'LOGIN_FAILED',
                    'app_users',
                    $user->user_id,
                    null,
                    ['attempted_username' => $request->username, 'reason' => 'account_locked'],
                    'failure',
                    $user->user_id
                );

                return back()->withInput($request->only('username'))->with('error', "تم قفل الحساب مؤقتاً بعد محاولات دخول فاشلة متكررة. حاول بعد {$minutesRemaining} دقيقة.");
            }

            if (AppUser::verifyPasswordHash($request->password, $user->password_hash)) {
                return $this->completePasswordVerification($request, $user);
            }

            $attempts = $this->recordFailedLoginAttempt($user, (string) $request->username);
            if ($attempts >= 5) {
                return back()->withInput($request->only('username'))->with('error', 'تم قفل الحساب مؤقتاً لمدة 15 دقيقة بسبب تكرار محاولات الدخول الخاطئة.');
            }

            return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
        }

        $candidates = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->join('employees', 'app_users.employee_id', '=', 'employees.employee_id')
            ->where('app_users.is_active', true)
            ->where('employees.employee_number', $loginIdentifier)
            ->select('app_users.*')
            ->orderBy('app_users.user_id')
            ->limit(10)
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->isLocked()) {
                continue;
            }
            if (AppUser::verifyPasswordHash($request->password, $candidate->password_hash)) {
                return $this->completePasswordVerification($request, $candidate);
            }
        }

        $singleCandidate = $candidates->count() === 1 ? $candidates->first() : null;
        if ($singleCandidate) {
            $this->recordFailedLoginAttempt($singleCandidate, (string) $request->username);
        } else {
            AuditLogService::log(
                'LOGIN_FAILED',
                'app_users',
                null,
                null,
                ['attempted_username' => $request->username],
                'failure',
                null
            );
        }

        return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
    }

    public function showTwoFactorChallenge(Request $request)
    {
        $pendingId = Session::get('pending_2fa_user_id');
        $expiresAt = (int) Session::get('pending_2fa_expires_at', 0);

        if (! $pendingId || $expiresAt < now()->timestamp) {
            Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);

            return redirect()->route('login')->with('error', 'انتهت جلسة التحقق بخطوتين؛ يرجى تسجيل الدخول مجدداً.');
        }

        return view('auth.two_factor');
    }

    public function verifyTwoFactorChallenge(Request $request)
    {
        $request->validate([
            'code' => 'required|string|size:6',
        ]);

        $pendingId = Session::get('pending_2fa_user_id');
        $expiresAt = (int) Session::get('pending_2fa_expires_at', 0);

        if (! $pendingId || $expiresAt < now()->timestamp) {
            Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);

            return redirect()->route('login')->with('error', 'انتهت صلاحية رمز التحقق؛ يرجى تسجيل الدخول مجدداً.');
        }

        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('user_id', $pendingId)
            ->where('is_active', true)
            ->first();

        if (! $user || ! $user->canAuthenticate() || $user->isLocked()) {
            Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);

            return redirect()->route('login')->with('error', 'الحساب غير متاح أو مقفل حالياً.');
        }

        $secret = $user->decryptedTwoFactorSecret();
        $codeInput = (string) $request->input('code');
        $replayKey = "totp_used:{$user->user_id}:".hash('sha256', $codeInput);
        if (! $secret || ! TotpAuthenticator::verifyCode($secret, $codeInput) || ! Cache::add($replayKey, 1, 120)) {
            $attempts = $this->recordFailedLoginAttempt($user, $user->username, 'invalid_2fa_code');
            if ($attempts >= 5) {
                Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);

                return redirect()->route('login')->with('error', 'تم قفل الحساب مؤقتاً بسبب تكرار إدخال رمز تحقق خاطئ.');
            }

            return back()->withErrors(['code' => 'رمز المصادقة الثنائية غير صحيح أو منتهي الصلاحية.']);
        }

        Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);
        $this->establishUserSession($request, $user, 'LOGIN');

        return $this->redirectToLanding($user)->with('success', 'تم التحقق وتسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
    }

    private function completePasswordVerification(Request $request, AppUser $user)
    {
        if (! $user->canAuthenticate()) {
            Session::forget(['pending_2fa_user_id', 'pending_2fa_expires_at']);

            return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
        }

        if (Hash::needsRehash($user->password_hash)) {
            $user->forceFill(['password_hash' => Hash::make($request->password)])->save();
        }

        if ($user->two_factor_enabled && $user->decryptedTwoFactorSecret()) {
            $request->session()->regenerate();
            Session::put([
                'pending_2fa_user_id' => $user->user_id,
                'pending_2fa_expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('auth.2fa.show');
        }

        $this->establishUserSession($request, $user, 'LOGIN');

        return $this->redirectToLanding($user)->with('success', 'تم تسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
    }

    private function recordFailedLoginAttempt(AppUser $user, string $attemptedUsername, string $reason = 'invalid_password'): int
    {
        $attempts = ((int) $user->failed_login_attempts) + 1;
        $lockedUntil = $attempts >= 5 ? now()->addMinutes(15) : $user->locked_until;

        $user->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $lockedUntil,
        ])->save();

        AuditLogService::log(
            'LOGIN_FAILED',
            'app_users',
            $user->user_id,
            null,
            [
                'attempted_username' => $attemptedUsername,
                'reason' => $reason,
                'failed_attempts' => $attempts,
                'locked_until' => $lockedUntil?->toIso8601String(),
            ],
            'failure',
            $user->user_id
        );

        return $attempts;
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

        if (! $user || ! $user->canAuthenticate() || $user->isSuperAdmin()) {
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
        $previousTokenHash = Cache::get("user_active_session:{$user->user_id}");
        $request->session()->regenerate();
        $sessionToken = bin2hex(random_bytes(32));
        $sessionTokenHash = hash('sha256', $sessionToken);

        $enforceSingleSession = $user->enforcesSingleActiveSession();
        $user->update([
            'last_login_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);
        if ($enforceSingleSession) {
            Cache::put("user_active_session:{$user->user_id}", $sessionTokenHash, now()->addHours(12));
        }

        if ($enforceSingleSession && $previousTokenHash && ! hash_equals($previousTokenHash, $sessionTokenHash)) {
            AuditLogService::log('SESSION_REPLACED', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'terminated_session_hash' => substr($previousTokenHash, 0, 12).'...',
                'new_ip' => $request->ip(),
            ]);

            RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                (string) $user->user_id,
                'session_replaced',
                'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة.'
            ));
        }

        $user->loadMissing(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit']);

        $primaryRole = $user->roles->first();
        $permissions = $user->effectivePermissions();

        Session::put([
            'logged_user_id' => $user->user_id,
            'logged_session_token' => $enforceSingleSession ? $sessionToken : null,
            'logged_session_issued_at' => (int) round(microtime(true) * 1000),
            'logged_last_activity_at' => now()->timestamp,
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
        $selfOptions = [];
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
                $entry = [
                    'value' => "user:{$u->user_id}",
                    'label' => "{$roleTitle} ({$u->username}){$suffix}",
                    'group' => $roleCode === 'EMPLOYEE_SELF' ? 'حسابات الكوادر (الخدمة الذاتية)' : 'الحسابات النشطة حسب الدور',
                ];

                if ($roleCode === 'EMPLOYEE_SELF') {
                    $selfOptions[] = $entry;
                } else {
                    $options[] = $entry;
                }
            }
        }

        // تضمين جميع الحسابات النشطة الأخرى (الأدوار المخصصة أو الحسابات غير المرتبطة بدور قياسي)
        foreach ($activeUsers as $u) {
            if (isset($seenUserIds[$u->user_id]) || $u->isSuperAdmin()) {
                continue;
            }
            $seenUserIds[$u->user_id] = true;
            $roleTitle = $u->roles->pluck('role_name')->filter()->implode(' / ') ?: 'بدون دور';
            $unitLabel = $u->scopeUnit?->unit_name_ar;
            $suffix = $unitLabel ? " — {$unitLabel}" : '';
            $options[] = [
                'value' => "user:{$u->user_id}",
                'label' => "{$roleTitle} ({$u->username}){$suffix}",
                'group' => 'حسابات بأدوار مخصصة / أخرى',
            ];
        }

        return array_merge($options, $selfOptions);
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
            $empId = Employee::active()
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
                $activeHash = Cache::get("user_active_session:{$userId}");
                if (is_string($activeHash) && hash_equals($activeHash, hash('sha256', (string) $sessionToken))) {
                    Cache::forget("user_active_session:{$userId}");
                }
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
