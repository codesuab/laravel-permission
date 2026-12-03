<?php

namespace Codesuab\Permission\Console\Commands;

use Codesuab\Permission\Models\Permission;
use Illuminate\Console\Command;

class MakePermissionCommand extends Command
{
    protected $signature = 'permission:make {resources*} {--crud}';
    protected $description = 'Create permissions';

    public function handle(): int
    {
        $permissionModel = config('permission.models.permission', Permission::class);

        foreach ($this->argument('resources') as $resource) {
            $permissions = $this->option('crud')
                ? $permissionModel::crud($resource)
                : [$resource];

            foreach ($permissions as $permission) {
                $created = $permissionModel::ensure($permission);
                $this->line("✓ {$created->slug}");
            }
        }

        return self::SUCCESS;
    }
}
