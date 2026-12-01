<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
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

        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        if (! $user) {
            $this->setPostgresAuditUser(null);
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

            return $this->unauthenticated($request, 'انتهت صلاحية الجلسة أو تم تعطيل الحساب.');
        }

        $sessionToken = Session::get('logged_session_token');
        if ($user->enforcesSingleActiveSession()) {
            $sessionTokenHash = $sessionToken ? hash('sha256', (string) $sessionToken) : '';
            if ($user->active_session_id && ($sessionTokenHash === '' || ! hash_equals((string) $user->active_session_id, $sessionTokenHash))) {
                $this->setPostgresAuditUser(null);
                Session::forget([
                    'logged_user_id',
                    'logged_session_token',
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
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->unauthenticated($request, 'تم تسجيل الدخول إلى هذا الحساب من جهاز أو متصفح آخر، فتم إنهاء هذه الجلسة تلقائياً.');
            }

            if (! $user->active_session_id) {
                $newToken = bin2hex(random_bytes(32));
                Session::put('logged_session_token', $newToken);
                $user->forceFill(['active_session_id' => hash('sha256', $newToken)])->save();
            }
        }

        $this->setPostgresAuditUser($user->user_id);

        $primaryRole = $user->roles->first();

        $request->attributes->set('auth_user', $user);
        View::share('currentUser', $user);

        $sessionState = [
            'logged_username' => $user->username,
            'logged_role_name' => $primaryRole?->role_name ?? 'مستخدم نظام',
            'logged_role_code' => $primaryRole?->role_code ?? 'EMPLOYEE_SELF',
            'logged_role_codes' => $user->roles->pluck('role_code')->values()->all(),
            'logged_is_super_admin' => $user->isSuperAdmin(),
            'logged_is_self' => $user->isSelfOnly(),
            'logged_scope_level' => $user->scope_level ?? 'self',
            'logged_scope_unit_id' => $user->scope_unit_id,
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
