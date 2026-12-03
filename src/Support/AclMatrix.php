<?php

namespace Codesuab\Permission\Support;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;

class AclMatrix
{
    public function build(?int $teamId = null): array
    {
        $roleModel = config('permission.models.role', Role::class);
        $permissionModel = config('permission.models.permission', Permission::class);

        $roles = $roleModel::query()->orderBy('name')->get();
        $permissions = $permissionModel::query()->orderBy('group')->orderBy('name')->get();
        $globalEnabled = (bool) config('permission.teams.global_permissions', true);

        $matrix = [];

        foreach ($roles as $role) {
            $query = $role->permissions();
            $pivotColumn = $query->qualifyPivotColumn('team_id');

            if ($teamId === null) {
                $query->whereNull($pivotColumn);
            } elseif ($globalEnabled) {
                $query->where(fn ($q) => $q->where($pivotColumn, $teamId)->orWhereNull($pivotColumn));
            } else {
                $query->where($pivotColumn, $teamId);
            }

            $matrix[$role->slug] = $query->pluck('slug')->unique()->values()->all();
        }

        return [
            'roles' => $roles->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
            ])->all(),
            'permissions' => $permissions->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'group' => $p->group,
            ])->all(),
            'matrix' => $matrix,
        ];
    }

    public function sync(Role $role, array $permissionSlugs, ?int $teamId = null): void
    {
        $role->syncPermissions($permissionSlugs, $teamId);
    }

    public function set(Role $role, string $permission, bool $allowed, ?int $teamId = null): void
    {
        if ($allowed) {
            $role->allow($permission, $teamId);

            return;
        }

        $role->deny($permission, $teamId);
    }
}
