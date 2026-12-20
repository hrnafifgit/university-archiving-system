<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAiOperationPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->attributes->get('ai_user');

        if ($user instanceof AppUser && $user->hasPermission($permission)) {
            return $next($request);
        }

        return response()->json([
            'ok' => false,
            'message' => 'لا يملك المستخدم صلاحية تنفيذ عملية المساعد المطلوبة.',
            'required_permission' => $permission,
        ], 403);
    }
}
