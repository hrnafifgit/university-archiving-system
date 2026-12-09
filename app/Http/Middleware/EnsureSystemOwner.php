<?php

namespace App\Http\Middleware;

use App\Models\AppUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSystemOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = AppUser::current($request);
        if ($user && $user->isSystemOwner()) {
            return $next($request);
        }

        $message = 'هذه الواجهة والعملية محصورتان بمسؤول النظام الحساس المعتمد.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}
