<?php

namespace Codesuab\Permission\Support;

use Illuminate\Routing\PendingResourceRegistration;
use Illuminate\Routing\Route;

class RouteMacros
{
    public static function register(): void
    {
        $registerMacro = function (string $name, callable $macro): void {
            if (! Route::hasMacro($name)) {
                Route::macro($name, $macro);
            }
        };

        $registerMacro('permission', function (...$permissions) {
            return $this->middleware('permission:'.collect($permissions)->flatten()->filter()->implode(','));
        });

        $registerMacro('canAll', function (...$permissions) {
            return $this->middleware('permission.all:'.collect($permissions)->flatten()->filter()->implode(','));
        });

        $registerMacro('role', function (...$roles) {
            return $this->middleware('role:'.collect($roles)->flatten()->filter()->implode(','));
        });

        $registerMacro('roleAll', function (...$roles) {
            return $this->middleware('role.all:'.collect($roles)->flatten()->filter()->implode(','));
        });

        $registerMacro('team', function (string $parameter = 'team') {
            return $this->middleware('permission.team:'.$parameter);
        });

        if (method_exists(PendingResourceRegistration::class, 'macro')
            && ! PendingResourceRegistration::hasMacro('can')) {
            PendingResourceRegistration::macro('can', function (string $resource) {
                return $this->middleware('permission.resource:'.$resource);
            });
        }
    }
}
