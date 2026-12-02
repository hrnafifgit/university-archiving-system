<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AppUser;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * API v1 — المصادقة وإدارة رموز الوصول
 *
 * POST   /api/v1/auth/token           — إنشاء رمز جديد (username + password)
 * GET    /api/v1/auth/tokens          — قائمة رموز الحساب الحالية
 * DELETE /api/v1/auth/token           — إلغاء الرمز الحالي
 * DELETE /api/v1/auth/tokens/{tokenId}— إلغاء رمز محدد
 * GET    /api/v1/me                   — بيانات المستخدم الحالي
 */
class ApiAuthController extends Controller
{
    public function createToken(Request $request): JsonResponse
    {
        $username = trim((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');
        $name = mb_substr(trim((string) $request->input('token_name', 'API Token')), 0, 100) ?: 'API Token';

        if ($username === '' || $password === '') {
            return response()->json([
                'success' => false,
                'message' => 'الحقلان username و password مطلوبان.',
            ], 422);
        }

        $requestedAbility = strtolower(trim((string) $request->input('abilities', 'read')));
        if ($requestedAbility === '') {
            $requestedAbility = 'read';
        }

        $validator = Validator::make([
            'abilities' => $requestedAbility,
            'expires_days' => $request->input('expires_days'),
        ], [
            'abilities' => ['required', Rule::in(['read', 'read,write'])],
            'expires_days' => $request->exists('expires_days')
                ? 'required|integer|min:1|max:365'
                : 'nullable',
        ], [
            'abilities.in' => 'قيمة الصلاحية abilities غير صالحة؛ القيم المسموحة هي read أو read,write فقط.',
            'expires_days.required' => 'مدة صلاحية الرمز expires_days مطلوبة ويجب أن تكون بين 1 و 365 يوماً.',
            'expires_days.integer' => 'مدة صلاحية الرمز expires_days يجب أن تكون عدداً صحيحاً بين 1 و 365.',
            'expires_days.min' => 'مدة صلاحية الرمز expires_days يجب أن تكون يوماً واحداً على الأقل (1..365).',
            'expires_days.max' => 'الحد الأقصى لصلاحية الرمز expires_days هو 365 يوماً.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $ttlDays = $request->exists('expires_days') ? (int) $request->input('expires_days') : 90;

        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->whereRaw('LOWER(username) = LOWER(?)', [$username])
            ->where('is_active', true)
            ->first();

        if (! $user || ! AppUser::verifyPasswordHash($password, $user->password_hash)) {
            AuditLogService::log('LOGIN_FAILED', 'app_users', null, null, [
                'attempted_username' => $username,
                'channel' => 'api_v1',
            ]);

            return response()->json([
                'success' => false,
                'message' => 'بيانات الاعتماد غير صحيحة.',
            ], 401);
        }

        $canWrite = $user->canIssueWriteToken();
        $abilities = ($requestedAbility === 'read,write' && $canWrite) ? 'read,write' : 'read';

        $rawToken = Str::random(64);
        $hash = hash_hmac('sha256', $rawToken, (string) config('app.key'));

        $apiToken = ApiToken::create([
            'user_id' => $user->user_id,
            'token_hash' => $hash,
            'token_name' => $name,
            'abilities' => $abilities,
            'expires_at' => now()->addDays($ttlDays),
        ]);

        $request->attributes->set('auth_user', $user);
        AuditLogService::log('API_TOKEN_CREATED', 'api_tokens', $apiToken->token_id, null, [
            'token_name' => $name,
            'abilities' => $abilities,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم إنشاء الرمز بنجاح.',
            'token' => $rawToken,
            'token_id' => $apiToken->token_id,
            'token_name' => $apiToken->token_name,
            'abilities' => $apiToken->abilities,
            'expires_at' => $apiToken->expires_at?->toIso8601String(),
        ], 201);
    }

    public function revokeToken(Request $request): JsonResponse
    {
        $apiToken = $request->attributes->get('api_token');

        if ($apiToken instanceof ApiToken) {
            $tokenId = $apiToken->token_id;
            $tokenName = $apiToken->token_name;
            $apiToken->delete();
            AuditLogService::log('API_TOKEN_REVOKED', 'api_tokens', $tokenId, ['token_name' => $tokenName], null);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم إلغاء الرمز بنجاح.',
        ]);
    }

    public function listTokens(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $tokens = ApiToken::where('user_id', $user->user_id)
            ->orderByDesc('created_at')
            ->get(['token_id', 'token_name', 'abilities', 'expires_at', 'last_used_at', 'created_at']);

        return response()->json([
            'success' => true,
            'data' => $tokens->map(fn ($t) => [
                'token_id' => $t->token_id,
                'token_name' => $t->token_name,
                'abilities' => $t->abilities,
                'expires_at' => $t->expires_at?->toIso8601String(),
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
                'is_expired' => $t->isExpired(),
            ]),
        ]);
    }

    public function revokeTokenById(Request $request, string $tokenId): JsonResponse
    {
        if (! Str::isUuid($tokenId)) {
            return response()->json(['success' => false, 'message' => 'معرف الرمز غير صالح.'], 404);
        }

        $currentToken = $request->attributes->get('api_token');
        $abilities = (array) $request->attributes->get('api_abilities', []);
        $isSelfRevoke = $currentToken instanceof ApiToken && (string) $currentToken->token_id === $tokenId;

        if (! $isSelfRevoke && ! in_array('write', $abilities, true)) {
            return response()->json([
                'success' => false,
                'message' => 'رمز القراءة فقط لا يملك صلاحية إلغاء رموز أخرى.',
            ], 403);
        }

        $user = AppUser::current($request);
        $token = ApiToken::where('token_id', $tokenId)
            ->where('user_id', $user->user_id)
            ->first();

        if (! $token) {
            return response()->json(['success' => false, 'message' => 'الرمز غير موجود.'], 404);
        }

        $tokenName = $token->token_name;
        $token->delete();
        AuditLogService::log('API_TOKEN_REVOKED', 'api_tokens', $tokenId, ['token_name' => $tokenName], null);

        return response()->json(['success' => true, 'message' => 'تم إلغاء الرمز.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        $token = $request->attributes->get('api_token');

        return response()->json([
            'success' => true,
            'data' => [
                'user_id' => $user->user_id,
                'username' => $user->username,
                'display_name' => $user->display_name,
                'scope_level' => $user->scope_level,
                'scope_unit_id' => $user->scope_unit_id,
                'scope_unit_name' => $user->scopeUnit?->unit_name_ar,
                'data_domain' => $user->data_domain ?? 'all',
                'allowed_staff_types' => $user->effectiveStaffTypes(),
                'staff_types_label' => $user->staff_types_label,
                'roles' => $user->roles->pluck('role_code')->values(),
                'permissions' => $user->effectivePermissions(),
                'employee_id' => $user->employee_id,
                'api_abilities' => $token?->abilities,
                'token_name' => $token?->token_name,
                'token_expires_at' => $token?->expires_at?->toIso8601String(),
            ],
        ]);
    }
}
