<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AppUser;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountSecurityController extends Controller
{
    /**
     * بوابة الحساب الذاتي والأمان وإدارة رموز API الشخصية.
     */
    public function show(Request $request)
    {
        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('user_id', session('logged_user_id'))
            ->firstOrFail();

        $tokens = ApiToken::where('user_id', $user->user_id)
            ->orderByDesc('created_at')
            ->get();

        $recentLogs = AuditLog::where('user_id', $user->user_id)
            ->latest('occurred_at')
            ->limit(20)
            ->get();

        $canIssueWriteToken = $this->canIssueWriteToken($user);

        $effectivePermissions = $user->effectivePermissions();

        return view('account.show', compact(
            'user',
            'tokens',
            'recentLogs',
            'canIssueWriteToken',
            'effectivePermissions'
        ));
    }

    /**
     * تحديث كلمة مرور الحساب الشخصي بعد التحقق من كلمة المرور الحالية.
     */
    public function updatePassword(Request $request)
    {
        $user = AppUser::where('user_id', session('logged_user_id'))->firstOrFail();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'confirmed'],
        ], [
            'current_password.required' => 'يرجى إدخال كلمة المرور الحالية للتحقق.',
            'password.min' => 'يجب ألا تقل كلمة المرور الجديدة عن 8 خانات وتضم أحرفاً وأرقاماً.',
            'password.confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق.',
        ]);

        if (!Hash::check($validated['current_password'], $user->password_hash)) {
            return back()->withErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.'])->with('error', 'كلمة المرور الحالية غير صحيحة.');
        }

        $user->update([
            'password_hash' => Hash::make($validated['password']),
        ]);

        $request->session()->regenerate();

        AuditLogService::log('PASSWORD_CHANGED', 'app_users', $user->user_id, null, [
            'username' => $user->username,
            'self_service' => true,
        ]);

        return redirect()->route('account.show')->with('success', 'تم تحديث كلمة المرور وتأمين جلستك بنجاح.');
    }

    /**
     * إصدار رمز وصول برمجي شخصي Bearer Token (يُعرض الرمز الخام مرة واحدة فقط).
     */
    public function storeToken(Request $request)
    {
        $user = AppUser::with(['roles.permissions', 'directPermissions'])
            ->where('user_id', session('logged_user_id'))
            ->firstOrFail();

        $validated = $request->validate([
            'token_name' => 'required|string|min:2|max:100',
            'abilities' => ['nullable', Rule::in(['read', 'read,write'])],
            'expires_days' => 'nullable|integer|min:0|max:3650',
        ]);

        $canWrite = $this->canIssueWriteToken($user);

        $requestedAbilities = $validated['abilities'] ?? 'read';
        $abilities = ($requestedAbilities === 'read,write' && $canWrite) ? 'read,write' : 'read';

        $ttlDays = (int) ($validated['expires_days'] ?? 90);
        $rawToken = Str::random(64);
        $hash = hash('sha256', $rawToken);

        $apiToken = ApiToken::create([
            'user_id' => $user->user_id,
            'token_hash' => $hash,
            'token_name' => trim($validated['token_name']),
            'abilities' => $abilities,
            'expires_at' => $ttlDays > 0 ? now()->addDays($ttlDays) : null,
        ]);

        AuditLogService::log('API_TOKEN_CREATED', 'api_tokens', $apiToken->token_id, null, [
            'token_name' => $apiToken->token_name,
            'abilities' => $apiToken->abilities,
            'via' => 'web_account_center',
        ]);

        return redirect()->route('account.show')
            ->with('success', 'تم إصدار رمز API بنجاح. انسخه الآن؛ لن يظهر مجدداً لأسباب أمنية.')
            ->with('plain_api_token', $rawToken)
            ->with('plain_api_token_name', $apiToken->token_name);
    }

    /**
     * إلغاء رمز API يخص المستخدم الحالي.
     */
    public function revokeToken(Request $request, string $tokenId)
    {
        if (!Str::isUuid($tokenId)) {
            abort(404);
        }

        $userId = (string) session('logged_user_id');
        $token = ApiToken::where('token_id', $tokenId)
            ->where('user_id', $userId)
            ->firstOrFail();

        $tokenName = $token->token_name;
        $token->delete();

        AuditLogService::log('API_TOKEN_REVOKED', 'api_tokens', $tokenId, [
            'token_name' => $tokenName,
        ], null);

        return redirect()->route('account.show')->with('success', "تم إلغاء الرمز ({$tokenName}) وإيقاف صلاحيته فوراً.");
    }

    /**
     * التحقق من أهلية المستخدم لإصدار رمز API بصلاحية الكتابة (ممنوع على الحسابات الذاتية self).
     */
    private function canIssueWriteToken(AppUser $user): bool
    {
        if ($user->isSelfOnly()) {
            return false;
        }

        return $user->isSuperAdmin()
            || $user->hasPermission('employees.create|employees.update')
            || $user->hasPermission('change_requests.create')
            || $user->hasPermission('decisions.create|decisions.update')
            || $user->hasPermission('archive.create|archive.update');
    }
}
