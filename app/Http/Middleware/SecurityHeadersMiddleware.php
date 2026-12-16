<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * تطبيق ترويسات الأمان القياسية لحماية المتصفح وواجهة API من هجمات
 * Clickjacking و MIME-Sniffing و XSS و Script Injection.
 */
class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $cspNonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $cspNonce);
        View::share('cspNonce', $cspNonce);
        Vite::useCspNonce($cspNonce);

        if ($request->isSecure()) {
            URL::forceScheme('https');
        }

        /** @var Response $response */
        $response = $next($request);

        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', true);
        $response->headers->set('X-Content-Type-Options', 'nosniff', true);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', true);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()', true);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin', true);
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin', true);
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none', true);
        $response->headers->set('X-XSS-Protection', '0', true);

        if (! $response->headers->has('Content-Security-Policy')) {
            $httpHost = $request->getHttpHost();
            $wsSources = ["'self'"];
            if ($httpHost !== '') {
                $wsSources[] = ($request->isSecure() ? 'wss://' : 'ws://').$httpHost;
                if (! $request->isSecure()) {
                    $reverbPort = (int) config('reverb.servers.reverb.port', 8080);
                    $wsSources[] = 'ws://'.$request->getHost().':'.$reverbPort;
                    if ($request->getHost() === 'localhost') {
                        $wsSources[] = 'ws://127.0.0.1:'.$reverbPort;
                    } elseif ($request->getHost() === '127.0.0.1') {
                        $wsSources[] = 'ws://localhost:'.$reverbPort;
                    }
                }
            }
            $connectSrc = 'connect-src '.implode(' ', array_unique($wsSources));

            $directives = [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$cspNonce}'",
                "script-src-elem 'self' 'nonce-{$cspNonce}'",
                "script-src-attr 'unsafe-inline'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                $connectSrc,
                "frame-src 'self' blob:",
                "frame-ancestors 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
            ];
            if ($request->isSecure()) {
                $directives[] = 'upgrade-insecure-requests';
            }
            $response->headers->set('Content-Security-Policy', implode('; ', $directives), true);
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', true);
        }

        return $response;
    }
}
