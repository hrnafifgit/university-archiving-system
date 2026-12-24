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

        if ($user && str_starts_with($permission, 'master_data.') && ! $user->isSuperAdmin()) {
            if ($permission !== 'master_data.view') {
                $message = 'عذراً! تعديل وإدارة البيانات المرجعية والهيكل التنظيمي محصور بمدير النظام فقط.';

                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 403);
                }

                $fallbackRoute = $user?->defaultLandingRoute() ?? route('dashboard');

                return redirect()->to($fallbackRoute)->with('error', $message);
            }

            if (! $user->isUniversityScoped()) {
                $message = 'عذراً! تبويب الهيكل التنظيمي متاح فقط لحسابات النطاق المكاني: الجامعة ككل.';

                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 403);
                }

                $fallbackRoute = $user?->defaultLandingRoute() ?? route('dashboard');

                return redirect()->to($fallbackRoute)->with('error', $message);
            }
        }

        if ($user && $user->hasPermission($permission)) {
            return $next($request);
        }

        $message = app()->environment('production')
            ? 'عذراً! ليس لديك صلاحية كافية لتنفيذ هذا الإجراء.'
            : 'عذراً! ليس لديك صلاحية كافية لتنفيذ هذا الإجراء (يتطلب صلاحية: '.$permission.').';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->routeIs('dashboard')) {
            abort(403, $message);
        }

        $fallbackRoute = $user?->defaultLandingRoute() ?? route('dashboard');
        if ($fallbackRoute === $request->fullUrl()) {
            abort(403, $message);
        }

        return redirect()->to($fallbackRoute)->with('error', $message);
    }
}
