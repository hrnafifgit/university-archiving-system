<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\EncryptionAtRestService;
use App\Support\TotpAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

        $pendingSetupSecret = null;
        $twoFactorUri = null;
        if (! $user->two_factor_enabled) {
            $pendingSetupSecret = (string) Session::get('pending_2fa_setup_secret');
            if ($pendingSetupSecret === '') {
                $pendingSetupSecret = TotpAuthenticator::generateSecret();
                Session::put('pending_2fa_setup_secret', $pendingSetupSecret);
            }
            $twoFactorUri = TotpAuthenticator::provisioningUri($pendingSetupSecret, $user->username);
        }

        if ($request->header('X-Pjax-Partial') !== '1' && ($request->ajax() || $request->get('ajax') == '1')) {
            return response()->json([
                'ok' => true,
                'html' => view('account.partials._security_workspace', compact(
                    'user',
                    'recentLogs',
                    'effectivePermissions',
                    'pendingSetupSecret',
                    'twoFactorUri'
                ))->render(),
            ]);
        }

        return view('account.show', compact(
            'user',
            'recentLogs',
            'effectivePermissions',
            'pendingSetupSecret',
            'twoFactorUri'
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

    /**
     * تفعيل المصادقة الثنائية TOTP بعد التحقق من الرمز
     */
    public function enableTwoFactor(Request $request): JsonResponse|RedirectResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $validated = $request->validate([
            'code' => 'required|string|size:6',
        ]);

        $secret = (string) Session::get('pending_2fa_setup_secret', '');
        if ($secret === '' || ! TotpAuthenticator::verifyCode($secret, (string) $validated['code'])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
                    'errors' => ['code' => ['رمز التحقق غير صحيح أو منتهي الصلاحية.']],
                ], 422);
            }

            return back()->withErrors(['two_factor_code' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.']);
        }

        $user->forceFill([
            'two_factor_enabled' => true,
            'two_factor_secret' => EncryptionAtRestService::encryptString($secret, '2fa'),
        ])->save();

        Session::forget('pending_2fa_setup_secret');

        AuditLogService::log('TWO_FACTOR_ENABLED', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'two_factor_enabled' => true,
        ]);

        $message = 'تم تفعيل المصادقة الثنائية (2FA) لحسابك بنجاح.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'two_factor_enabled' => true, 'message' => $message]);
        }

        return redirect()->route('account.show')->with('success', $message);
    }

    /**
     * تعطيل المصادقة الثنائية TOTP بعد التحقق من كلمة المرور الحالية
     */
    public function disableTwoFactor(Request $request): JsonResponse|RedirectResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
        ]);

        if (! AppUser::verifyPasswordHash($validated['current_password'], $user->password_hash)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'كلمة المرور الحالية غير صحيحة.',
                    'errors' => ['current_password' => ['كلمة المرور الحالية غير صحيحة.']],
                ], 422);
            }

            return back()->withErrors(['disable_2fa_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }

        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_secret' => null,
        ])->save();

        AuditLogService::log('TWO_FACTOR_DISABLED', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'two_factor_enabled' => false,
        ]);

        $message = 'تم تعطيل المصادقة الثنائية لحسابك.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'two_factor_enabled' => false, 'message' => $message]);
        }

        return redirect()->route('account.show')->with('success', $message);
    }
}
