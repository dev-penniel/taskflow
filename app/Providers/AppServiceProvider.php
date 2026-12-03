<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\BusinessContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        $this->app->scoped(BusinessContext::class, fn (): BusinessContext => new BusinessContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('view-reports', function (User $user): bool {
            if ($user->isAdmin() || $user->hasPermission(Permission::ViewReports)) {
                return true;
            }

            $business = app(BusinessContext::class)->current();

            return $business !== null && $business->isManageableBy($user);
        });

        Gate::define('manage-users', fn (User $user): bool => $user->isAdmin()
            || $user->hasPermission(Permission::ManageUsers));

        Gate::define('manage-businesses', fn (User $user): bool => $user->isAdmin()
            || $user->hasPermission(Permission::ManageBusinesses));

        Gate::define('manage-learning', fn (User $user): bool => $user->isAdmin()
            || $user->hasPermission(Permission::ManageLearning));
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
