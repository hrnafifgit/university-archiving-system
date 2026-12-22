<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules\Password;

class AccountSecurityController extends Controller
{
    /**
     * بوابة الحساب الذاتي والأمان.
     */
    public function show(Request $request)
    {
        $user = $this->currentUser();
        if (! $user) {
            abort(401);
        }
        $user->loadMissing(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit']);

        $recentLogs = AuditLog::where('user_id', $user->user_id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        $effectivePermissions = $user->effectivePermissions();

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'html' => view('account.partials._security_workspace', compact(
                    'user',
                    'recentLogs',
                    'effectivePermissions'
                ))->render(),
            ]);
        }

        return view('account.show', compact(
            'user',
            'recentLogs',
            'effectivePermissions'
        ));
    }

    /**
     * تحديث كلمة مرور الحساب الشخصي بعد التحقق من كلمة المرور الحالية.
     */
    public function updatePassword(Request $request)
    {
        $user = $this->currentUser();
        if (! $user) {
            abort(401);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', 'different:current_password', Password::min(8)->letters()->mixedCase()->numbers(), 'confirmed'],
        ], [
            'current_password.required' => 'يرجى إدخال كلمة المرور الحالية للتحقق.',
            'password.different' => 'يجب أن تختلف كلمة المرور الجديدة عن كلمة المرور الحالية.',
            'password.min' => 'يجب ألا تقل كلمة المرور الجديدة عن 8 خانات وتضم أحرفاً وأرقاماً.',
            'password.confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق.',
        ]);

        if (! AppUser::verifyPasswordHash($validated['current_password'], $user->password_hash)) {
            AuditLogService::log('PASSWORD_CHANGE_FAILED', 'app_users', $user->user_id, null, [
                'username' => $user->username,
                'reason' => 'invalid_current_password',
            ], 'failure', $user->user_id);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'كلمة المرور الحالية غير صحيحة.',
                    'errors' => ['current_password' => ['كلمة المرور الحالية غير صحيحة.']],
                ], 422);
            }

            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.'])->with('error', 'كلمة المرور الحالية غير صحيحة.');
        }

        $updatePayload = [
            'password_hash' => Hash::make($validated['password']),
            'password_changed_at' => now(),
            'force_password_change' => false,
        ];

        $request->session()->regenerate();
        $nowMs = (int) round(microtime(true) * 1000);
        Cache::put("user_session_invalid_before:{$user->user_id}", $nowMs, now()->addDays(30));
        Cache::put("user_session_invalid_reason:{$user->user_id}", 'security', now()->addDays(30));
        Session::put('logged_session_issued_at', $nowMs + 1);

        if ($user->enforcesSingleActiveSession()) {
            $newSessionToken = bin2hex(random_bytes(32));
            Cache::put("user_active_session:{$user->user_id}", hash('sha256', $newSessionToken), now()->addHours(12));
            Session::put('logged_session_token', $newSessionToken);
        }

        $user->update($updatePayload);

        AuditLogService::log('PASSWORD_CHANGED', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'self_service' => true,
            'sessions_rotated' => true,
        ]);

        $message = 'تم تحديث كلمة المرور وتأمين جلستك وإلغاء الجلسات السابقة بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()->route('account.show')->with('success', $message);
    }
}
