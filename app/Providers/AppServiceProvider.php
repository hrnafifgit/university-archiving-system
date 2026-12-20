<?php

namespace App\Providers;

use App\Http\Middleware\EnsureDesktopAuthenticated;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ContractorContract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Policies\ChangeRequestPolicy;
use App\Policies\ContractPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\EmployeeDecisionPolicy;
use App\Policies\EmployeePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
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
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(EmployeeDecision::class, EmployeeDecisionPolicy::class);
        Gate::policy(ContractorContract::class, ContractPolicy::class);
        Gate::policy(ChangeRequest::class, ChangeRequestPolicy::class);

        Blade::if('perm', function (string $permission): bool {
            return AppUser::canCurrent($permission);
        });

        Broadcast::routes([
            'middleware' => ['web', EnsureDesktopAuthenticated::class],
        ]);
        if (is_file(base_path('routes/channels.php'))) {
            require base_path('routes/channels.php');
        }

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        $trustedProxies = config('app.trusted_proxies');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $trusted = trim($trustedProxies) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));
        } else {
            $trusted = $this->app->environment('production')
                ? []
                : ['127.0.0.1', '::1'];
        }
        TrustProxies::at($trusted);

        RateLimiter::for('login', function (Request $request): array {
            $identifier = strtolower(trim((string) (
                $request->input('username')
                ?: $request->input('target')
                ?: $request->session()->get('pending_2fa_user_id', '')
            )));

            return [
                Limit::perMinute(6)->by($identifier.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->ip());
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

        RateLimiter::for('ai-internal', function (Request $request): Limit {
            $aiUserId = trim((string) $request->header('X-AI-User-Id', 'anon'));

            return Limit::perMinute(120)->by($request->ip().'|'.$aiUserId);
        });

        RateLimiter::for('ai-assistant', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id.'|'.$request->ip() : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });

        RateLimiter::for('heavy-export', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id.'|'.$request->ip() : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('browse-search', function (Request $request): Limit {
            $user = AppUser::current($request);
            $key = $user ? 'user:'.$user->user_id.'|'.$request->ip() : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }
}
