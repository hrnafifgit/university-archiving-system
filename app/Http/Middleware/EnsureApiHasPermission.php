<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * التحقق من صلاحية المستخدم عبر REST API v1 مع استجابة JSON موحدة دائماً.
 */
class EnsureApiHasPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = AppUser::current($request);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'غير مصادق. يرجى تقديم رمز Bearer صالح.',
            ], 401);
        }

        if (!$user->hasPermission($permission)) {
            return response()->json([
                'success' => false,
                'message' => 'عذراً! ليس لديك صلاحية كافية لتنفيذ هذا الإجراء (يتطلب صلاحية: ' . $permission . ').',
            ], 403);
        }

        // For write operations via API, ensure the token itself includes 'write' or 'admin' ability
        // and re-verify the user still satisfies write-token eligibility.
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $abilities = $request->attributes->get('api_abilities', []);
            if (! is_array($abilities) || (! in_array('write', $abilities, true) && ! in_array('admin', $abilities, true))) {
                return response()->json([
                    'success' => false,
                    'message' => 'رمز الوصول المستخدم مقتصر على القراءة فقط (read) ولا يملك صلاحية التعديل.',
                ], 403);
            }

            if (! $user->canIssueWriteToken()) {
                return response()->json([
                    'success' => false,
                    'message' => 'الحساب لم يعد مخولاً لتنفيذ عمليات الكتابة عبر API.',
                ], 403);
            }
        }

        return $next($request);
    }
}
