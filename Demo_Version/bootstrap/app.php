<?php

use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxiesEnv = env('TRUSTED_PROXIES');
        if (is_string($trustedProxiesEnv) && trim($trustedProxiesEnv) !== '') {
            $trusted = trim($trustedProxiesEnv) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxiesEnv))));
        } else {
            $trusted = env('APP_ENV', 'production') === 'production'
                ? []
                : ['127.0.0.1', '::1'];
        }

        $middleware->trustProxies(at: $trusted);
        $middleware->append(SecurityHeadersMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
