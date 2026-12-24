<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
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
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Resolve dotted granular permissions via cached authorization map to avoid
        // repeated Spatie role/permission queries on every request.
        Gate::before(function ($user, string $ability): ?bool {
            if (! $user instanceof User || ! str_contains($ability, '.')) {
                return null;
            }

            return in_array($ability, $user->cachedPermissions(), true);
        });
    }
}
