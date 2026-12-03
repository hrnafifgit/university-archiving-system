<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHasPermission
{
    /**
     * التحقق من امتلاك المستخدم للصلاحية المطلوبة وفق مصفوفة الأدوار في قاعدة البيانات.
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = AppUser::current($request);

        if ($user && $user->hasPermission($permission)) {
            return $next($request);
        }

        $message = 'عذراً! ليس لديك صلاحية كافية لتنفيذ هذا الإجراء (يتطلب صلاحية: ' . $permission . ').';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->routeIs('dashboard')) {
            abort(403, $message);
        }

        return redirect()->route('dashboard')->with('error', $message);
    }
}
