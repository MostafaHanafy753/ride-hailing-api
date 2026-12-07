<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureRateLimiting();
        $this->configureModelStrictness();
    }

    /**
     * Every API call is throttled per authenticated user, falling back to the
     * caller's IP for the unauthenticated endpoints (register, login, webhooks
     * carry their own signature check).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /**
     * Lazy loading and silently dropped attributes are bugs that hide until
     * production, so they fail loudly on a developer machine instead.
     */
    private function configureModelStrictness(): void
    {
        if ($this->app->environment('local')) {
            Model::shouldBeStrict();
        }
    }
}
