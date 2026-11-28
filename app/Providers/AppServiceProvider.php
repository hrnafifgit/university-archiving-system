<?php

namespace App\Providers;

use App\Models\AppUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production') || $this->isProxiedHttpsRequest()) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request) {
            $username = strtolower(trim((string) $request->input('username', '')));

            return Limit::perMinute(6)->by($username.'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('api-token', function (Request $request) {
            $username = strtolower(trim((string) $request->input('username', '')));

            return Limit::perMinute(10)->by($username.'|'.$request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }

    /**
     * Detect requests arriving via an HTTPS reverse proxy or tunnel (e.g., Cloudflare Tunnel, ngrok, Render).
     */
    private function isProxiedHttpsRequest(): bool
    {
        if ($this->app->runningInConsole()) {
            return false;
        }

        $request = request();
        $forwardedProto = strtolower((string) $request->header('x-forwarded-proto', ''));

        if ($forwardedProto !== '' && str_starts_with(trim(explode(',', $forwardedProto)[0]), 'https')) {
            return true;
        }

        $cfVisitor = strtolower((string) $request->header('cf-visitor', ''));

        return str_contains($cfVisitor, '"scheme":"https"');
    }
}
