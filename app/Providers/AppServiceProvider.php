<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // API docs (/docs/api, /docs/api.json) are public on local and staging only, 403 elsewhere.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => $this->app->environment(['local', 'staging']));

        // POST /auth/login: 5 attempts per minute per e-mail + IP (brute-force protection), then 429.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(config('menel.login_attempts_per_minute'))
            ->by(Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip())));
    }
}
