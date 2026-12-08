<?php

namespace App\Providers;

use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();

        // Administration: locations, users, categories (and later, displays).
        // Checked server-side on every admin route via the "can" middleware.
        Gate::define('manage-system', fn (User $user): bool => $user->is_active && $user->isAdmin());

        // Board entries and announcements for one location.
        Gate::define('manage-location', fn (User $user, Location $location): bool => $user->canManageLocation($location));

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Reasonable for non-technical staff, with no external breach-check
        // service calls (the app has no external integrations).
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(10)
                ->letters()
                ->numbers()
            : null,
        );
    }
}
