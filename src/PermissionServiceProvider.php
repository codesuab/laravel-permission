<?php

namespace Codesuab\Permission;

use Codesuab\Permission\Authorization\PermissionAuthorizer;
use Codesuab\Permission\Authorization\PermissionManager;
use Codesuab\Permission\Authorization\PolicyPermission;
use Codesuab\Permission\Console\Commands\InstallCommand;
use Codesuab\Permission\Console\Commands\MakePermissionCommand;
use Codesuab\Permission\Console\Commands\SeedCommand;
use Codesuab\Permission\Console\Commands\SyncRoutesCommand;
use Codesuab\Permission\Middleware\PermissionAllMiddleware;
use Codesuab\Permission\Middleware\PermissionMiddleware;
use Codesuab\Permission\Middleware\ResourcePermissionMiddleware;
use Codesuab\Permission\Middleware\RoleAllMiddleware;
use Codesuab\Permission\Middleware\RoleMiddleware;
use Codesuab\Permission\Middleware\TeamMiddleware;
use Codesuab\Permission\Support\AclMatrix;
use Codesuab\Permission\Support\InertiaShare;
use Codesuab\Permission\Support\RouteMacros;
use Codesuab\Permission\Support\TeamContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PermissionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/permission.php', 'permission');

        $this->app->singleton(PermissionManager::class);
        $this->app->singleton(PermissionAuthorizer::class);
        $this->app->alias(PermissionManager::class, 'permission');

        $this->app->singleton(TeamContext::class);
        $this->app->alias(TeamContext::class, 'permission.team.context');

        $this->app->singleton(PolicyPermission::class);
        $this->app->singleton(AclMatrix::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/permission.php' => config_path('permission.php'),
            ], 'permission-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'permission-migrations');

            $this->commands([
                InstallCommand::class,
                MakePermissionCommand::class,
                SeedCommand::class,
                SyncRoutesCommand::class,
            ]);
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $router = $this->app['router'];
        $router->aliasMiddleware('permission.team', TeamMiddleware::class);
        $router->aliasMiddleware('permission', PermissionMiddleware::class);
        $router->aliasMiddleware('permission.all', PermissionAllMiddleware::class);
        $router->aliasMiddleware('role', RoleMiddleware::class);
        $router->aliasMiddleware('role.all', RoleAllMiddleware::class);
        $router->aliasMiddleware('permission.resource', ResourcePermissionMiddleware::class);

        Gate::before(function ($user, $ability, $arguments = []) {
            $result = app(PolicyPermission::class)->check($user, $ability, (array) $arguments);

            return $result === true ? true : null;
        });

        Blade::if('permission', fn ($permission) => app('permission')->check(auth()->user(), (string) $permission));
        Blade::if('anypermission', fn (...$permissions) => app('permission')->any(auth()->user(), Arr::flatten($permissions)));
        Blade::if('allpermissions', fn (...$permissions) => app('permission')->all(auth()->user(), Arr::flatten($permissions)));
        Blade::if('role', fn ($role) => app('permission')->hasRole(auth()->user(), (string) $role));
        Blade::if('anyrole', fn (...$roles) => app('permission')->hasAnyRole(auth()->user(), Arr::flatten($roles)));
        Blade::if('allroles', fn (...$roles) => app('permission')->hasAllRoles(auth()->user(), Arr::flatten($roles)));

        RouteMacros::register();
        InertiaShare::register();
    }
}
