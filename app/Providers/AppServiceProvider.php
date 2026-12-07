<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        // Short, stable names in polymorphic columns (audit_logs.subject_type) instead of PHP class names,
        // so renaming a class does not break stored rows and the admin API can expose them as-is.
        Relation::morphMap([
            'report' => Report::class,
            'user' => User::class,
            'category' => Category::class,
        ]);

        // API docs (/docs/api, /docs/api.json) are public on local and staging only, 403 elsewhere.
        Gate::define('viewApiDocs', fn (?User $user = null): bool => $this->app->environment(['local', 'staging']));

        // POST /auth/forgot-password and /auth/reset-password: 5 per minute per IP (mail flooding, token guessing).
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(config('menel.password_reset_attempts_per_minute'))
            ->by((string) $request->ip()));

        // POST /auth/login: 5 attempts per minute per e-mail + IP (brute-force protection), then 429.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(config('menel.login_attempts_per_minute'))
            ->by(Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip())));
    }
}
