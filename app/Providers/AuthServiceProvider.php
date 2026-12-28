<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        $this->app->bind(\App\Security\Sgi\SgiAccess::class, fn ($app) =>
            new \App\Security\Sgi\SgiAccess($app['db']->connection()));
        $this->app->bind(\App\Security\Sgi\RoleAdministration::class, fn ($app) =>
            new \App\Security\Sgi\RoleAdministration($app['db']->connection(), $app->make(\App\Security\Sgi\SgiAccess::class)));
        $this->app->bind(\App\Services\Sgi\PlanningService::class, fn ($app) =>
            new \App\Services\Sgi\PlanningService($app['db']->connection(), $app->make(\App\Security\Sgi\SgiAccess::class)));
        $this->app->bind(\App\Services\Sgi\SpaceService::class, fn ($app) =>
            new \App\Services\Sgi\SpaceService($app['db']->connection(), $app->make(\App\Security\Sgi\SgiAccess::class), $app->make(\App\Services\Sgi\PlanningService::class)));
        foreach (\App\Security\Sgi\SgiAccess::PERMISSIONS as $permission) {
            Gate::define($permission, fn (User $user) =>
                \Illuminate\Support\Facades\Schema::hasTable('sgi_user_roles')
                && \Illuminate\Support\Facades\Schema::hasTable('sgi_role_permissions')
                && app(\App\Security\Sgi\SgiAccess::class)->allows($user, $permission));
        }

        RateLimiter::for('login', function (Request $request): array {
            $correo = mb_strtolower(trim((string) $request->input('correo', '')));
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($correo !== '' ? $correo . '|' . $ip : $ip),
            ];
        });

        RateLimiter::for('login-ip', function (Request $request): array {
            return [
                Limit::perMinute(15)->by((string) $request->ip()),
            ];
        });

        Gate::define('access-panel', function (User $user): bool {
            return $this->esAdministrador($user);
        });
        Gate::define('manage-equipment-state', fn (User $user): bool =>
            (int)$user->estado === 1 && strtolower(trim((string)$user->rol)) === 'superadmin');
        Gate::define('sgi.delete-asset', fn (User $user): bool =>
            (int)$user->estado === 1 && strtolower(trim((string)$user->rol)) === 'superadmin');
        Gate::define('manage-access-accounts', fn (User $user): bool =>
            (int)$user->estado===1 && ($this->esAdministrador($user)
                || (\Illuminate\Support\Facades\Schema::hasTable('sgi_user_roles')
                    && app(\App\Security\Sgi\SgiAccess::class)->allows($user,'sgi.security.manage'))));
    }

    private function esAdministrador(User $user): bool
    {
        $rol = strtolower(trim((string) ($user->rol ?? '')));

        return in_array($rol, ['admin', 'administrador', 'superadmin'], true);
    }
}
