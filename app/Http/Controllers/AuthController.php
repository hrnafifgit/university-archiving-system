<?php

namespace App\Http\Controllers;

use App\Events\Realtime\UserSecurityStateChanged;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\Employee;
use App\Models\EmploymentStatus;
use App\Models\JobPosition;
use App\Models\OrganizationalUnit;
use App\Models\Scopes\ActiveOnlyScope;
use App\Services\AuditLogService;
use App\Services\EncryptionAtRestService;
use App\Services\WorkflowService;
use App\Support\Realtime\RealtimeDispatcher;
use App\Support\StaffConstants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    /**
     * شاشة انتظار موافقة الجهاز النشط للجهاز الثاني.
     */
    public function showPendingApproval(Request $request, string $token)
    {
        if (Session::get('pending_login_approval_token') !== $token) {
            return redirect()->route('login')->with('error', 'طلب الموافقة غير صالح أو منتهي الصلاحية.');
        }

        $payload = Cache::get("login_approval:{$token}");
        if (! is_array($payload) || ($payload['status'] ?? '') !== 'pending' || (int) ($payload['expires_at'] ?? 0) <= now()->timestamp) {
            Session::forget('pending_login_approval_token');

            return redirect()->route('login')->with('error', 'انتهت مهلة انتظار موافقة الجهاز النشط. يرجى المحاولة من جديد.');
        }

        return view('auth.pending-approval', [
            'token' => $token,
            'remainingSeconds' => max(1, (int) $payload['expires_at'] - now()->timestamp),
            'deviceLabel' => (string) ($payload['device_label'] ?? 'متصفح غير معروف'),
            'ip' => (string) ($payload['ip'] ?? ''),
        ]);
    }

    /**
     * فحص حالة طلب الموافقة (Polling) وإتمام الدخول مرة واحدة عند الموافقة.
     */
    public function checkPendingApprovalStatus(Request $request, string $token)
    {
        if (Session::get('pending_login_approval_token') !== $token) {
            return response()->json([
                'ok' => false,
                'status' => 'invalid',
                'message' => 'طلب الموافقة غير صالح.',
                'redirect' => route('login'),
            ], 403);
        }

        $cacheKey = "login_approval:{$token}";
        $payload = Cache::get($cacheKey);
        if (! is_array($payload)) {
            Session::forget('pending_login_approval_token');

            return response()->json([
                'ok' => false,
                'status' => 'expired',
                'message' => 'انتهت مهلة انتظار موافقة الجهاز النشط.',
                'redirect' => route('login'),
            ]);
        }

        $locked = false;
        $lockKey = "login_approval_lock:{$token}";
        $lock = Cache::lock($lockKey, 5);
        if (! $lock->get()) {
            return response()->json([
                'ok' => true,
                'status' => 'pending',
                'remaining_seconds' => max(1, (int) ($payload['expires_at'] ?? 0) - now()->timestamp),
            ]);
        }

        try {
            $payload = Cache::get($cacheKey);
            if (! is_array($payload)) {
                Session::forget('pending_login_approval_token');

                return response()->json([
                    'ok' => false,
                    'status' => 'expired',
                    'message' => 'انتهت مهلة انتظار موافقة الجهاز النشط.',
                    'redirect' => route('login'),
                ]);
            }

            $status = (string) ($payload['status'] ?? 'pending');
            if ($status === 'pending' && (int) ($payload['expires_at'] ?? 0) <= now()->timestamp) {
                Cache::forget($cacheKey);
                Session::forget('pending_login_approval_token');
                AuditLogService::log('LOGIN_APPROVAL_TIMEOUT', 'app_users', $payload['user_id'] ?? null, null, [
                    'new_ip' => $payload['ip'] ?? null,
                ]);

                return response()->json([
                    'ok' => false,
                    'status' => 'expired',
                    'message' => 'انتهت مهلة انتظار موافقة الجهاز النشط دون رد. تم رفض الدخول حمايةً للحساب.',
                    'redirect' => route('login'),
                ]);
            }

            if ($status === 'denied') {
                Cache::forget($cacheKey);
                Session::forget('pending_login_approval_token');

                return response()->json([
                    'ok' => false,
                    'status' => 'denied',
                    'message' => 'تم رفض طلب الدخول من قِبل الجهاز النشط.',
                    'redirect' => route('login'),
                ]);
            }

            if ($status === 'approved') {
                Cache::forget($cacheKey);
                Session::forget('pending_login_approval_token');
                $user = AppUser::where('user_id', $payload['user_id'] ?? '')
                    ->where('is_active', true)
                    ->first();

                if (! $user || ! $user->canAuthenticate()) {
                    return response()->json([
                        'ok' => false,
                        'status' => 'expired',
                        'message' => 'تعذر إتمام الدخول؛ الحساب غير متاح حالياً.',
                        'redirect' => route('login'),
                    ]);
                }

                $this->establishUserSession($request, $user, 'LOGIN_APPROVED_BY_ACTIVE_SESSION');

                return response()->json([
                    'ok' => true,
                    'status' => 'approved',
                    'redirect' => $user->defaultLandingRoute(),
                ]);
            }

            return response()->json([
                'ok' => true,
                'status' => 'pending',
                'remaining_seconds' => max(0, (int) ($payload['expires_at'] ?? 0) - now()->timestamp),
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * إلغاء طلب الموافقة من الجهاز الثاني.
     */
    public function cancelPendingApproval(Request $request, string $token)
    {
        if (Session::get('pending_login_approval_token') === $token) {
            $payload = Cache::get("login_approval:{$token}");
            if (is_array($payload) && ! empty($payload['user_id'])) {
                Cache::forget("user_pending_login_approval:{$payload['user_id']}");
            }
            Cache::forget("login_approval:{$token}");
            Session::forget('pending_login_approval_token');
        }

        return redirect()->route('login')->with('info', 'تم إلغاء طلب تسجيل الدخول.');
    }

    /**
     * فحص وجود طلب موافقة دخول معلق للجهاز النشط (آلية احتياطية موثوقة بجانب Reverb).
     */
    public function pendingLoginApproval(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => true, 'pending' => null, 'permissions_updated_at' => 0]);
        }

        $permUpdatedAt = (int) Cache::get("user_permissions_updated_at:{$user->user_id}", 0);

        if (! $user->enforcesSingleActiveSession()) {
            return response()->json(['ok' => true, 'pending' => null, 'permissions_updated_at' => $permUpdatedAt]);
        }

        $token = Cache::get("user_pending_login_approval:{$user->user_id}");
        // تحديث نبض النشاط طالما أن المتصفح مفتوح فعلياً، وتوقفه فور إغلاق المتصفح
        $activeHash = Cache::get("user_active_session:{$user->user_id}");
        $sessionToken = Session::get('logged_session_token');
        if (is_string($activeHash) && is_string($sessionToken) && $sessionToken !== '' && hash_equals($activeHash, hash('sha256', $sessionToken))) {
            Cache::put("user_active_session_seen_at:{$user->user_id}", now()->timestamp, now()->addHours(12));
        }
        if (! is_string($token) || $token === '') {
            return response()->json(['ok' => true, 'pending' => null, 'permissions_updated_at' => $permUpdatedAt]);
        }

        $payload = Cache::get("login_approval:{$token}");
        if (! is_array($payload) || ($payload['status'] ?? '') !== 'pending' || (string) ($payload['user_id'] ?? '') !== (string) $user->user_id) {
            Cache::forget("user_pending_login_approval:{$user->user_id}");

            return response()->json(['ok' => true, 'pending' => null, 'permissions_updated_at' => $permUpdatedAt]);
        }

        $remaining = (int) ($payload['expires_at'] ?? 0) - now()->timestamp;
        if ($remaining <= 0) {
            Cache::forget("user_pending_login_approval:{$user->user_id}");

            return response()->json(['ok' => true, 'pending' => null, 'permissions_updated_at' => $permUpdatedAt]);
        }

        return response()->json([
            'ok' => true,
            'permissions_updated_at' => $permUpdatedAt,
            'pending' => [
                'action' => 'login_approval_requested',
                'message' => 'توجد محاولة تسجيل دخول جديدة إلى حسابك من جهاز آخر.',
                'meta' => [
                    'approval_token' => $token,
                    'ip' => (string) ($payload['ip'] ?? ''),
                    'device_label' => (string) ($payload['device_label'] ?? 'متصفح ويب'),
                    'requested_at' => (string) ($payload['requested_at'] ?? ''),
                    'expires_in' => $remaining,
                ],
            ],
        ]);
    }

    /**
     * رد الجهاز الأول (المتصل حالياً) على طلب تسجيل الدخول الجديد.
     */
    public function respondToLoginApproval(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'غير مصرح.'], 401);
        }

        $validated = $request->validate([
            'approval_token' => 'required|string|max:128',
            'decision' => 'required|in:approve,deny',
        ]);

        $token = $validated['approval_token'];
        $cacheKey = "login_approval:{$token}";
        $lock = Cache::lock("login_approval_lock:{$token}", 5);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'message' => 'الطلب قيد المعالجة حالياً، يرجى المحاولة بعد لحظة.'], 409);
        }

        try {
            $payload = Cache::get($cacheKey);

            if (! is_array($payload) || (string) ($payload['user_id'] ?? '') !== (string) $user->user_id || ($payload['status'] ?? '') !== 'pending') {
                return response()->json(['ok' => false, 'message' => 'طلب الموافقة غير موجود أو منتهي الصلاحية.'], 404);
            }

            if ((int) ($payload['expires_at'] ?? 0) <= now()->timestamp) {
                Cache::forget($cacheKey);

                return response()->json(['ok' => false, 'message' => 'انتهت مهلة الطلب.'], 410);
            }

            if ($validated['decision'] === 'approve') {
                $payload['status'] = 'approved';
                Cache::put($cacheKey, $payload, now()->addSeconds(60));
                Cache::forget("user_pending_login_approval:{$user->user_id}");
                Cache::forget("user_active_session:{$user->user_id}");
                Cache::forget("user_active_session_seen_at:{$user->user_id}");

                AuditLogService::log('LOGIN_APPROVED_BY_ACTIVE_SESSION', 'app_users', $user->user_id, null, [
                    'username' => $user->username,
                    'new_ip' => $payload['ip'] ?? null,
                    'device_label' => $payload['device_label'] ?? null,
                ]);

                AppUser::clearSessionState();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return response()->json([
                    'ok' => true,
                    'status' => 'approved',
                    'message' => 'تمت الموافقة على دخول الجهاز الجديد وإنهاء هذه الجلسة.',
                    'redirect' => route('login'),
                ]);
            }

            $payload['status'] = 'denied';
            Cache::put($cacheKey, $payload, now()->addSeconds(60));
            Cache::forget("user_pending_login_approval:{$user->user_id}");

            AuditLogService::log('LOGIN_DENIED_BY_ACTIVE_SESSION', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'blocked_ip' => $payload['ip'] ?? null,
                'device_label' => $payload['device_label'] ?? null,
            ]);

            return response()->json([
                'ok' => true,
                'status' => 'denied',
                'message' => 'تم رفض محاولة الدخول بنجاح. نوصي بتغيير كلمة المرور إذا لم تكن أنت من حاول الدخول.',
            ]);
        } finally {
            $lock->release();
        }
    }

    private function summarizeUserAgent(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Microsoft Edge',
            str_contains($ua, 'Chrome/') => 'Google Chrome',
            str_contains($ua, 'Firefox/') => 'Mozilla Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'متصفح ويب',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'جهاز غير معروف',
        };

        return "{$browser} — {$os}";
    }

    public function showLogin(Request $request)
    {
        if (Session::has('logged_user_id')) {
            return $this->redirectToLanding();
        }

        $quickLoginOptions = [];
        if ($this->isQuickLoginEnabled()) {
            $quickLoginOptions = $this->buildQuickLoginOptions();
        }

        $clientIp = (string) ($request->ip() ?? '0.0.0.0');
        $browser = $this->resolveLoginBrowserClient($request);
        $ipSprayState = $this->getBrowserLockState($this->ipSprayLockCacheKey($clientIp));
        $ipActiveLockUntil = (int) Cache::get($this->ipActiveLockoutCacheKey($clientIp), 0);
        $activeLockoutUntil = max(
            $ipSprayState['is_locked'] ? $ipSprayState['locked_until'] : 0,
            $ipActiveLockUntil > now()->timestamp ? $ipActiveLockUntil : 0
        );
        $response = response()->view('auth.login', [
            'quickLoginOptions' => $quickLoginOptions,
            'activeLockoutUntil' => $activeLockoutUntil,
        ]);
        if ($browser['cookie']) {
            $response->withCookie($browser['cookie']);
        }

        return $response;
    }

    public function showRegister()
    {
        if (Session::has('logged_user_id')) {
            return $this->redirectToLanding();
        }

        return view('auth.register');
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
            'gender' => 'nullable|in:male,female,M,F,ذكر,أنثى',
            'organizational_unit_id' => 'nullable|exists:organizational_units,organizational_unit_id',
        ], [
            'username.unique' => 'اسم المستخدم هذا محجوز مسبقاً، يرجى اختيار اسم مستخدم آخر.',
            'username.alpha_dash' => 'يجب أن يحتوي اسم المستخدم على أحرف إنجليزية وأرقام وشرطات فقط بدون مسافات.',
            'password.min' => 'يجب ألا تقل كلمة المرور عن 8 خانات وتضم أحرفاً وأرقاماً لضمان الحماية.',
            'password.confirmed' => 'تأكيد كلمة المرور غير متطابق مع كلمة المرور المدخلة.',
            'full_name_ar.required' => 'الاسم الكامل مطلوب للتحقق من هوية مقدم الطلب.',
        ]);

        $username = $validated['username'];
        if (AppUser::withoutGlobalScope(ActiveOnlyScope::class)->whereRaw('LOWER(username) = ?', [$username])->exists()) {
            return back()->withInput()->withErrors([
                'username' => 'اسم المستخدم هذا محجوز مسبقاً، يرجى اختيار اسم مستخدم آخر.',
            ]);
        }

        $empNumber = ! empty($validated['employee_number']) ? trim($validated['employee_number']) : null;
        $natId = ! empty($validated['national_id']) ? trim($validated['national_id']) : null;

        // منع ربط أي حساب عام مجهول بسجل موظف قائم باستخدام البصمة العمياء دون مسح كامل الجدول
        $matchedEmployee = null;
        if ($empNumber) {
            $matchedEmployee = Employee::where('employee_number', $empNumber)->first();
        }
        if (! $matchedEmployee && $natId) {
            $candidates = EncryptionAtRestService::blindIndexCandidates($natId, 'pii');
            if (! empty($candidates) && Employee::hasNationalIdHashColumn()) {
                $matchedEmployee = Employee::query()
                    ->whereIn('national_id_hash', $candidates)
                    ->first(['employee_id']);
            }
        }

        if ($matchedEmployee) {
            AuditLogService::log('REGISTER_EXISTING_MATCH_BLOCKED', 'employees', $matchedEmployee->employee_id, null, [
                'attempted_username' => $username,
            ], 'denied');

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', 'تعذر إتمام التسجيل الذاتي بالبيانات المدخلة؛ يرجى مراجعة البيانات أو التواصل مع إدارة النظام لتفعيل حسابك.');
        }

        DB::beginTransaction();
        try {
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

            $hasEmployeeOnboardingData = ! empty($validated['staff_type']) || $empNumber !== null;

            if ($hasEmployeeOnboardingData) {
                $staffType = $validated['staff_type'] ?? 'academic';
                $isDual = $staffType === 'dual' || $request->boolean('is_dual_role');
                $today = now()->toDateString();

                $activeStatus = EmploymentStatus::defaultActive();
                $defaultPos = JobPosition::where('position_name_ar', 'مثبت')->first()
                    ?? JobPosition::first();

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
                    'gender' => StaffConstants::normalizeGender($validated['gender'] ?? null) ?? StaffConstants::GENDER_MALE,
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
            } else {
                WorkflowService::submitChangeRequest(
                    $user,
                    null,
                    'personal_data',
                    [
                        'username' => $username,
                        'full_name_ar' => trim($validated['full_name_ar']),
                        '_activate_user_id' => $user->user_id,
                    ],
                    'app_users',
                    $user->user_id,
                    null,
                    'طلب تفعيل حساب مستخدم جديد بانتظار المراجعة والاعتماد: '.trim($validated['full_name_ar']),
                    'accreditation',
                    'system',
                    'web_portal'
                );
            }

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
        $clientIp = (string) ($request->ip() ?? '0.0.0.0');
        $browser = [
            'id' => $clientIp,
            'fingerprint' => 'ip:'.hash('sha256', $clientIp),
            'cookie' => null,
        ];
        $browserLockKey = $this->browserLockCacheKey($loginIdentifier, $browser['fingerprint']);
        $ipSprayLockKey = $this->ipSprayLockCacheKey($clientIp);

        // التحقق أولاً من الحظر الخاص بمصدر الطلب (IP + اسم المستخدم أو IP عام ضد التخمين الموزع) دون حظر حساب المستخدم نفسه أبداً
        $ipSprayState = $this->getBrowserLockState($ipSprayLockKey);
        if ($ipSprayState['is_locked']) {
            $secondsRemaining = max(1, $ipSprayState['locked_until'] - now()->timestamp);
            $minutesRemaining = max(1, (int) ceil($secondsRemaining / 60));

            AuditLogService::log(
                'LOGIN_FAILED',
                'app_users',
                null,
                null,
                [
                    'attempted_username' => $request->username,
                    'reason' => 'ip_spray_locked',
                    'lock_level' => $ipSprayState['lock_level'],
                    'source_ip_hash' => substr($browser['fingerprint'], 3, 16),
                ],
                'failure',
                null
            );

            $this->rememberIpActiveLockout($clientIp, $ipSprayState['locked_until']);

            return back()
                ->withInput($request->only('username'))
                ->with('login_lockout_until', $ipSprayState['locked_until'])
                ->with('error', "تم حظر محاولات تسجيل الدخول من هذا العنوان مؤقتاً بعد محاولات فاشلة متكررة. حاول بعد {$minutesRemaining} دقيقة.");
        }

        $browserLockState = $this->getBrowserLockState($browserLockKey);
        if ($browserLockState['is_locked']) {
            $secondsRemaining = max(1, $browserLockState['locked_until'] - now()->timestamp);
            $minutesRemaining = max(1, (int) ceil($secondsRemaining / 60));

            AuditLogService::log(
                'LOGIN_FAILED',
                'app_users',
                null,
                null,
                [
                    'attempted_username' => $request->username,
                    'reason' => 'source_locked',
                    'lock_level' => $browserLockState['lock_level'],
                    'source_ip_hash' => substr($browser['fingerprint'], 3, 16),
                ],
                'failure',
                null
            );

            $this->rememberIpActiveLockout($clientIp, $browserLockState['locked_until']);

            return back()
                ->withInput($request->only('username'))
                ->with('login_lockout_until', $browserLockState['locked_until'])
                ->with('error', "تم حظر تسجيل الدخول من هذا الجهاز/العنوان لهذا المستخدم مؤقتاً بعد محاولات فاشلة متكررة. حاول بعد {$minutesRemaining} دقيقة.");
        }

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

                return $this->withBrowserCookie(
                    back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.'),
                    $browser['cookie']
                );
            }

            // قفل إداري يدوي على الحساب (إن فُرض من مدير النظام) يظل محترماً، لكن محاولات الدخول الخاطئة لا تقفل الحساب أبداً
            if ($user->isLocked()) {
                $secondsRemaining = max(1, (int) ($user->locked_until->getTimestamp() - now()->getTimestamp()));
                $minutesRemaining = max(1, (int) ceil($secondsRemaining / 60));
                AuditLogService::log(
                    'LOGIN_FAILED',
                    'app_users',
                    $user->user_id,
                    null,
                    ['attempted_username' => $request->username, 'reason' => 'account_locked'],
                    'failure',
                    $user->user_id
                );

                return $this->withBrowserCookie(
                    back()
                        ->withInput($request->only('username'))
                        ->with('login_lockout_until', $user->locked_until->getTimestamp())
                        ->with('error', "تم قفل الحساب مؤقتاً من قِبل الإدارة. حاول بعد {$minutesRemaining} دقيقة."),
                    $browser['cookie']
                );
            }

            if (AppUser::verifyPasswordHash($request->password, $user->password_hash)) {
                $this->clearBrowserLockState($browserLockKey);
                $this->clearIpActiveLockout($clientIp);

                return $this->withBrowserCookie($this->completePasswordVerification($request, $user), $browser['cookie']);
            }

            return $this->handleBrowserFailedAttempt($request, $browserLockKey, $browser, $user);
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
                $this->clearBrowserLockState($browserLockKey);
                $this->clearIpActiveLockout($clientIp);

                return $this->withBrowserCookie($this->completePasswordVerification($request, $candidate), $browser['cookie']);
            }
        }

        $singleCandidate = $candidates->count() === 1 ? $candidates->first() : null;

        return $this->handleBrowserFailedAttempt($request, $browserLockKey, $browser, $singleCandidate);
    }

    private function completePasswordVerification(Request $request, AppUser $user)
    {
        if (! $user->canAuthenticate()) {
            return back()->withInput($request->only('username'))->with('error', 'اسم المستخدم أو كلمة المرور غير صحيحة، أو تم تعطيل الحساب.');
        }

        if (Hash::needsRehash($user->password_hash)) {
            $user->forceFill(['password_hash' => Hash::make($request->password)])->save();
        }

        if ($user->enforcesSingleActiveSession()) {
            $previousTokenHash = Cache::get("user_active_session:{$user->user_id}");
            $lastSeenAt = (int) Cache::get("user_active_session_seen_at:{$user->user_id}", 0);
            $isRecentlyActive = is_string($previousTokenHash)
                && $previousTokenHash !== ''
                && $lastSeenAt > 0
                && (now()->timestamp - $lastSeenAt) < 60;

            if ($isRecentlyActive) {
                $rateKey = "login_approval_rate:{$user->user_id}";
                $attempts = (int) Cache::get($rateKey, 0);
                if ($attempts >= 3) {
                    return back()->with('error', 'تم إرسال عدة طلبات موافقة دخول مؤخراً لهذا الحساب. يرجى الانتظار بضع دقائق ثم المحاولة.');
                }
                Cache::put($rateKey, $attempts + 1, now()->addMinutes(5));

                $approvalToken = bin2hex(random_bytes(32));
                $expiresIn = 90;
                $deviceLabel = $this->summarizeUserAgent((string) $request->userAgent());
                $requestedAt = now()->format('H:i:s');

                Cache::put("login_approval:{$approvalToken}", [
                    'user_id' => (string) $user->user_id,
                    'status' => 'pending',
                    'ip' => (string) $request->ip(),
                    'device_label' => $deviceLabel,
                    'requested_at' => $requestedAt,
                    'expires_at' => now()->timestamp + $expiresIn,
                ], now()->addSeconds($expiresIn + 30));
                Cache::put("user_pending_login_approval:{$user->user_id}", $approvalToken, now()->addSeconds($expiresIn + 30));

                $request->session()->put('pending_login_approval_token', $approvalToken);

                AuditLogService::log('LOGIN_APPROVAL_REQUESTED', 'app_users', $user->user_id, null, [
                    'username' => $user->username,
                    'new_ip' => $request->ip(),
                    'device_label' => $deviceLabel,
                ]);

                RealtimeDispatcher::dispatch(new UserSecurityStateChanged(
                    (string) $user->user_id,
                    'login_approval_requested',
                    'توجد محاولة تسجيل دخول جديدة إلى حسابك من جهاز آخر.',
                    [
                        'approval_token' => $approvalToken,
                        'ip' => (string) $request->ip(),
                        'device_label' => $deviceLabel,
                        'requested_at' => $requestedAt,
                        'expires_in' => $expiresIn,
                    ]
                ));

                return redirect()->route('login.pending', ['token' => $approvalToken]);
            }
        }

        $this->establishUserSession($request, $user, 'LOGIN');

        return $this->redirectToLanding($user)->with('success', 'تم تسجيل الدخول بنجاح إلى نظام الأرشفة الجامعي.');
    }

    /**
     * @return array{id: string, fingerprint: string, cookie: ?Cookie}
     */
    private function resolveLoginBrowserClient(Request $request): array
    {
        $cookieName = 'uas_login_client_id';
        $existing = (string) $request->cookie($cookieName, '');
        $hasValidCookie = Str::isUuid($existing);
        $clientId = $hasValidCookie ? $existing : (string) Str::uuid();
        $cookie = $hasValidCookie ? null : cookie(
            $cookieName,
            $clientId,
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        );

        $fingerprint = $hasValidCookie
            ? 'cid:'.$clientId
            : 'ua:'.hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent());

        return ['id' => $clientId, 'fingerprint' => $fingerprint, 'cookie' => $cookie];
    }

    private function withBrowserCookie($response, $cookie)
    {
        if ($cookie && method_exists($response, 'withCookie')) {
            return $response->withCookie($cookie);
        }

        return $response;
    }

    private function browserLockCacheKey(string $identifier, string $fingerprint): string
    {
        return 'uas_login_source_lock:'.hash('sha256', strtolower(trim($identifier)).'|'.$fingerprint);
    }

    private function ipSprayLockCacheKey(string $ip): string
    {
        return 'uas_login_ip_spray_lock:'.hash('sha256', trim($ip));
    }

    private function ipActiveLockoutCacheKey(string $ip): string
    {
        return 'uas_login_ip_active_lockout:'.hash('sha256', trim($ip));
    }

    private function rememberIpActiveLockout(string $ip, int $lockedUntil): void
    {
        $ttl = $lockedUntil - now()->timestamp;
        if ($ttl <= 0) {
            return;
        }
        $key = $this->ipActiveLockoutCacheKey($ip);
        $current = (int) Cache::get($key, 0);
        if ($lockedUntil > $current) {
            Cache::put($key, $lockedUntil, now()->addSeconds($ttl + 5));
        }
    }

    private function clearIpActiveLockout(string $ip): void
    {
        Cache::forget($this->ipActiveLockoutCacheKey($ip));
    }

    /**
     * @return array{failed_attempts: int, lock_level: int, locked_until: int, is_locked: bool}
     */
    private function getBrowserLockState(string $cacheKey): array
    {
        $state = Cache::get($cacheKey);
        if (! is_array($state)) {
            return ['failed_attempts' => 0, 'lock_level' => 0, 'locked_until' => 0, 'is_locked' => false];
        }

        $lockedUntil = (int) ($state['locked_until'] ?? 0);

        return [
            'failed_attempts' => (int) ($state['failed_attempts'] ?? 0),
            'lock_level' => (int) ($state['lock_level'] ?? 0),
            'locked_until' => $lockedUntil,
            'is_locked' => $lockedUntil > now()->timestamp,
        ];
    }

    private function clearBrowserLockState(string $cacheKey): void
    {
        Cache::forget($cacheKey);
    }

    /**
     * زيادة عداد الحظر الذري لمصدر الطلب فقط (IP + اسم المستخدم، وIP عام ضد التخمين الموزّع).
     * لا يُقفَل حساب المستخدم نفسه نهائياً بسبب المحاولات الفاشلة حتى لا يتمكن المهاجم من تعطيل حساب مستخدم بريء.
     */
    private function handleBrowserFailedAttempt(Request $request, string $browserLockKey, array $browser, ?AppUser $user = null)
    {
        $maxAttempts = 5;
        $maxSprayAttempts = 20;
        $baseMinutes = 3;
        $maxMinutes = 240; // 4 ساعات كحد أقصى للمضاعفة

        $clientIp = (string) ($request->ip() ?? '0.0.0.0');
        $ipSprayLockKey = $this->ipSprayLockCacheKey($clientIp);

        $incrementLock = function (string $key, int $threshold) use ($baseMinutes, $maxMinutes): array {
            $lock = Cache::lock('lock:'.$key, 3);
            $lock->block(2);
            try {
                $state = $this->getBrowserLockState($key);
                $attempts = $state['failed_attempts'] + 1;
                $lockLevel = $state['lock_level'];
                $lockedUntil = $state['is_locked'] ? $state['locked_until'] : 0;

                if ($attempts >= $threshold) {
                    $lockLevel++;
                    $lockMinutes = (int) min($maxMinutes, $baseMinutes * (2 ** ($lockLevel - 1)));
                    $lockedUntil = now()->timestamp + ($lockMinutes * 60);
                    $attempts = 0;
                }

                $newState = [
                    'failed_attempts' => $attempts,
                    'lock_level' => $lockLevel,
                    'locked_until' => $lockedUntil,
                ];
                Cache::put($key, $newState, now()->addHours(24));

                return $newState;
            } finally {
                $lock->release();
            }
        };

        $sourceState = $incrementLock($browserLockKey, $maxAttempts);
        $sprayState = $incrementLock($ipSprayLockKey, $maxSprayAttempts);

        $effectiveLockedUntil = max((int) $sourceState['locked_until'], (int) $sprayState['locked_until']);
        $attempts = (int) $sourceState['failed_attempts'];
        $lockLevel = (int) max($sourceState['lock_level'], $sprayState['lock_level']);

        if ($user) {
            $user->forceFill([
                'failed_login_attempts' => ((int) $user->failed_login_attempts) + 1,
            ])->save();
        }

        AuditLogService::log(
            'LOGIN_FAILED',
            'app_users',
            $user?->user_id,
            null,
            [
                'attempted_username' => $request->username,
                'reason' => $effectiveLockedUntil > 0 ? 'source_locked' : 'invalid_password',
                'source_ip_hash' => substr($browser['fingerprint'], 3, 16),
                'source_failed_attempts' => $sourceState['locked_until'] > 0 ? $maxAttempts : $attempts,
                'lock_level' => $lockLevel,
                'locked_until' => $effectiveLockedUntil > 0 ? date('c', $effectiveLockedUntil) : null,
            ],
            'failure',
            $user?->user_id
        );

        if ($effectiveLockedUntil > 0) {
            $this->rememberIpActiveLockout($clientIp, $effectiveLockedUntil);
            $lockMinutes = (int) max(1, ceil(($effectiveLockedUntil - now()->timestamp) / 60));

            return back()
                ->withInput($request->only('username'))
                ->with('login_lockout_until', $effectiveLockedUntil)
                ->with('error', "تم حظر تسجيل الدخول من هذا الجهاز/العنوان مؤقتاً لمدة {$lockMinutes} دقائق بسبب تكرار المحاولات الخاطئة.");
        }

        $remaining = max(0, $maxAttempts - $attempts);
        $remainingLabel = match ($remaining) {
            1 => 'محاولة واحدة',
            2 => 'محاولتان',
            default => "{$remaining} محاولات",
        };

        return back()
            ->withInput($request->only('username'))
            ->with('login_remaining_attempts', $remaining)
            ->with('error', "اسم المستخدم أو كلمة المرور غير صحيحة. تبقت {$remainingLabel} قبل حظر هذا العنوان مؤقتاً.");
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
            Cache::put("user_active_session_seen_at:{$user->user_id}", now()->timestamp, now()->addHours(12));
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
                    Cache::forget("user_active_session_seen_at:{$userId}");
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
