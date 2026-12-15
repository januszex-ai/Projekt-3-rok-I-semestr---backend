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
    public function register(): void {}

    public function boot(): void
    {
        Relation::morphMap([
            'report' => Report::class,
            'user' => User::class,
            'category' => Category::class,
        ]);

        Gate::define('viewApiDocs', fn (?User $user = null): bool => $this->app->environment(['local', 'staging']));

        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(config('menel.password_reset_attempts_per_minute'))
            ->by((string) $request->ip()));

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(config('menel.login_attempts_per_minute'))
            ->by(Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip())));
    }
}
