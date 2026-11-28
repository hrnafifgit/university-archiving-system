<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * يتحقق من Bearer Token في header التفويض
 * ويضع auth_user على Request attributes تماماً كما يفعل EnsureDesktopAuthenticated.
 */
class EnsureApiBearerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = $this->extractToken($request);

        if (!$raw) {
            return response()->json([
                'success' => false,
                'message' => 'مطلوب رمز تفويض Bearer. أرسل Authorization: Bearer <token>',
            ], 401);
        }

        $hash = hash('sha256', $raw);
        $apiToken = ApiToken::where('token_hash', $hash)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                  ->orWhere('expires_at', '>', now());
            })
            ->first();

        if (!$apiToken) {
            return response()->json([
                'success' => false,
                'message' => 'الرمز غير صالح أو منتهي الصلاحية.',
            ], 401);
        }

        $user = AppUser::with(['roles.permissions', 'directPermissions', 'employee', 'scopeUnit'])
            ->where('user_id', $apiToken->user_id)
            ->where('is_active', true)
            ->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'الحساب المرتبط بهذا الرمز معطّل أو محذوف.',
            ], 401);
        }

        // Update last_used_at asynchronously (non-blocking)
        $apiToken->timestamps = false;
        $apiToken->last_used_at = now();
        $apiToken->save();

        // Set Postgres audit context
        $this->setPostgresAuditUser($user->user_id);

        // Attach token abilities to request attributes (never dynamic model attribute)
        $abilities = array_values(array_filter(array_map('trim', explode(',', $apiToken->abilities ?? 'read'))));
        $request->attributes->set('auth_user', $user);
        $request->attributes->set('api_token', $apiToken);
        $request->attributes->set('api_abilities', $abilities);

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            return trim(substr($header, 7));
        }

        return null;
    }

    private function setPostgresAuditUser(?string $userId): void
    {
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SELECT set_config('app.current_user_id', ?, false)", [$userId ?? '']);
            }
        } catch (\Throwable) {
            // ignore
        }
    }
}
