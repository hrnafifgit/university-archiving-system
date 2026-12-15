<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnsureDesktopAuthenticated
{
    /**
     * التحقق من جلسة المستخدم النشط وتمرير الصلاحيات الكاملة (الأدوار + الاستثنائية)
     * وتمرير معرف المستخدم لقاعدة البيانات لمشغلات التدقيق.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = Session::get('logged_user_id');
        if (! $userId) {
            $this->setPostgresAuditUser(null);

            return $this->unauthenticated($request, 'يجب تسجيل الدخول أولاً للوصول إلى نظام إدارة وأرشفة الكادر.');
        }

        $user = AppUser::with(['employee', 'scopeUnit'])
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        if (! $user || $user->isLocked()) {
            $this->setPostgresAuditUser(null);
            AppUser::clearSessionState();

            return $this->unauthenticated(
                $request,
                $user?->isLocked()
                    ? 'تم قفل هذا الحساب مؤقتاً؛ يرجى المحاولة لاحقاً أو مراجعة مدير النظام.'
                    : 'انتهت صلاحية الجلسة أو تم تعطيل الحساب.'
            );
        }

        $timeoutMinutes = $user->session_timeout_minutes ? (int) $user->session_timeout_minutes : null;
        $lastActivityAt = Session::get('logged_last_activity_at');
        if ($timeoutMinutes !== null && $timeoutMinutes > 0 && $lastActivityAt !== null) {
            if ((now()->timestamp - (int) $lastActivityAt) > ($timeoutMinutes * 60)) {
                $this->setPostgresAuditUser(null);
                AppUser::clearSessionState();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->unauthenticated($request, "انتهت مهلة الجلسة بعد {$timeoutMinutes} دقيقة من عدم النشاط، يرجى إعادة تسجيل الدخول.");
            }
        }

        $invalidBefore = Cache::get("user_session_invalid_before:{$user->user_id}");
        if ($invalidBefore !== null && (int) Session::get('logged_session_issued_at', 0) < (int) $invalidBefore) {
            $this->setPostgresAuditUser(null);
            AppUser::clearSessionState();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->unauthenticated($request, 'تم تحديث بيانات الأمان أو كلمة المرور، يرجى إعادة تسجيل الدخول.');
        }

        $sessionToken = Session::get('logged_session_token');
        if ($user->enforcesSingleActiveSession()) {
            $sessionTokenHash = $sessionToken ? hash('sha256', (string) $sessionToken) : '';
            $sessionWasIssued = is_string($sessionToken) && $sessionToken !== '';
            $sessionMismatch = $user->active_session_id
                ? ($sessionTokenHash === '' || ! hash_equals((string) $user->active_session_id, $sessionTokenHash))
                : $sessionWasIssued;

            if ($sessionMismatch) {
                $this->setPostgresAuditUser(null);
                AppUser::clearSessionState();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->unauthenticated($request, 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');
            }

            if (! $user->active_session_id && ! $sessionWasIssued) {
                $newToken = bin2hex(random_bytes(32));
                Session::put('logged_session_token', $newToken);
                $user->forceFill(['active_session_id' => hash('sha256', $newToken)])->save();
            }
        }

        $this->setPostgresAuditUser($user->user_id);

        $authPayload = $user->hydratedAuthPayload();

        $request->attributes->set('auth_user', $user);
        $request->setUserResolver(static fn (): AppUser => $user);
        View::share('currentUser', $user);

        $sessionState = [
            'logged_username' => $user->username,
            'logged_role_name' => $authPayload['primary_role_name'],
            'logged_role_code' => $authPayload['primary_role_code'],
            'logged_role_codes' => $authPayload['role_codes'],
            'logged_is_super_admin' => $user->isSuperAdmin(),
            'logged_is_self' => $user->isSelfOnly(),
            'logged_scope_level' => $authPayload['scope_level'],
            'logged_scope_unit_id' => $authPayload['scope_unit_id'],
            'logged_employee_id' => $user->employee_id,
            'logged_permissions' => $user->effectivePermissions(),
        ];

        $dirty = [];
        foreach ($sessionState as $key => $value) {
            if (Session::get($key) !== $value) {
                $dirty[$key] = $value;
            }
        }
        if ($dirty !== []) {
            Session::put($dirty);
        }

        Session::put('logged_last_activity_at', now()->timestamp);

        if ($user->force_password_change && ! $request->routeIs(['account.show', 'account.password.update', 'logout'])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'يجب تغيير كلمة المرور قبل متابعة استخدام النظام.',
                    'force_password_change' => true,
                    'redirect_url' => route('account.show'),
                ], 423);
            }

            return redirect()->route('account.show')
                ->with('warning', 'مطلوب تغيير كلمة المرور الحالية قبل متابعة استخدام النظام.');
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->setPostgresAuditUser(null);
    }

    private function setPostgresAuditUser(?string $userId): void
    {
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT set_config('app.current_user_id', ?, false)", [$userId ?? '']);
            }
        } catch (\Throwable $e) {
            // ignore outside pgsql
        }
    }

    private function unauthenticated(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->with('error', $message);
    }
}
