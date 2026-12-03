<?php

namespace Codesuab\Permission\Console\Commands;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Illuminate\Console\Command;

class SeedCommand extends Command
{
    protected $signature = 'permission:seed';
    protected $description = 'Create the default super-admin role';

    public function handle(): int
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $roleModel = config('permission.models.role', Role::class);

        $permissionModel::ensure('*');

        $role = $roleModel::createRole(
            config('permission.super_admin.role', 'super-admin')
        );

        $role->update([
            'is_system' => true,
            'is_active' => true,
        ]);

        $role->allow('*');

        $this->info('Super admin role ready.');

        return self::SUCCESS;
    }
}
