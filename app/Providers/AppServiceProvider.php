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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        RateLimiter::for('login', function (Request $request): array {
            $identifier = strtolower(trim((string) ($request->input('username') ?: $request->input('target', ''))));

            return [
                Limit::perMinute(6)->by($identifier.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('api-token', function (Request $request): array {
            $username = strtolower(trim((string) $request->input('username', '')));

            return [
                Limit::perMinute(10)->by($username.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('account-security', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id.'|'.$request->ip() : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('alerts-scan', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id.'|'.$request->ip() : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }
}
