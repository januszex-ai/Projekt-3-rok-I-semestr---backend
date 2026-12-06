<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
    }
}
