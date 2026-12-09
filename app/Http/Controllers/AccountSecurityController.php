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
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers(), 'confirmed'],
        ], [
            'current_password.required' => 'يرجى إدخال كلمة المرور الحالية للتحقق.',
            'password.min' => 'يجب ألا تقل كلمة المرور الجديدة عن 8 خانات وتضم أحرفاً وأرقاماً.',
            'password.confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق.',
        ]);

        if (! AppUser::verifyPasswordHash($validated['current_password'], $user->password_hash)) {
            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.'])->with('error', 'كلمة المرور الحالية غير صحيحة.');
        }

        $updatePayload = [
            'password_hash' => Hash::make($validated['password']),
        ];

        $request->session()->regenerate();
        $nowMs = (int) round(microtime(true) * 1000);
        Cache::put("user_session_invalid_before:{$user->user_id}", $nowMs, now()->addDays(30));
        Session::put('logged_session_issued_at', $nowMs + 1);

        if ($user->enforcesSingleActiveSession()) {
            $newSessionToken = bin2hex(random_bytes(32));
            $updatePayload['active_session_id'] = hash('sha256', $newSessionToken);
            Session::put('logged_session_token', $newSessionToken);
        }

        $user->update($updatePayload);

        AuditLogService::log('PASSWORD_CHANGED', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'self_service' => true,
            'sessions_rotated' => true,
        ]);

        return redirect()->route('account.show')->with('success', 'تم تحديث كلمة المرور وتأمين جلستك وإلغاء الجلسات السابقة بنجاح.');
    }
}
