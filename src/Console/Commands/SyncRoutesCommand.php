<?php

namespace Codesuab\Permission\Console\Commands;

use Codesuab\Permission\Models\Permission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

class SyncRoutesCommand extends Command
{
    protected $signature = 'permission:sync-routes';
    protected $description = 'Generate CRUD permissions from resource controllers';

    public function handle(): int
    {
        $permissionModel = config('permission.models.permission', Permission::class);

        $map = [
            'index' => 'view',
            'show' => 'view',
            'create' => 'create',
            'store' => 'create',
            'edit' => 'update',
            'update' => 'update',
            'destroy' => 'delete',
        ];

        $synced = [];

        foreach (Route::getRoutes() as $route) {
            $method = strtolower($route->getActionMethod());

            if (! isset($map[$method])) {
                continue;
            }

            $action = $route->getActionName();

            if (! str_contains($action, '@')) {
                continue;
            }

            [$controller] = explode('@', $action, 2);

            $short = str($controller)->afterLast('\\')->beforeLast('Controller')->toString();

            if (! $short) {
                continue;
            }

            $resource = str($short)->kebab()->toString();
            $permission = "$resource.{$map[$method]}";

            if (isset($synced[$permission])) {
                continue;
            }

            $permissionModel::ensure($permission);
            $synced[$permission] = true;

            $this->line("✓ $permission");
        }

        if ($synced === []) {
            $this->info('No resource controller permissions found.');
        }

        return self::SUCCESS;
    }
}
