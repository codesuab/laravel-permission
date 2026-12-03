<?php

namespace Codesuab\Permission\Traits;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

trait HasPermissions
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.models.role', Role::class),
            config('permission.tables.user_roles', 'user_roles')
        )->withPivot('team_id')->withTimestamps();
    }

    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.models.permission', Permission::class),
            config('permission.tables.user_permissions', 'user_permissions')
        )->withPivot('team_id')->withTimestamps();
    }

    public function role(string|array $roles, int|string|null $teamId = null): static
    {
        $roleModel = config('permission.models.role', Role::class);
        $ids = $roleModel::query()->whereIn('slug', (array) $roles)->pluck('id');

        $query = $this->scopePivotByTeam($this->roles(), $teamId);
        $query->syncWithoutDetaching(
            $ids->mapWithKeys(fn ($id) => [$id => ['team_id' => $teamId]])->all()
        );

        app('permission')->clear($this);

        return $this;
    }

    public function assignRole(string|array $roles, int|string|null $teamId = null): static
    {
        return $this->role($roles, $teamId);
    }

    public function rolesSync(array $roles, int|string|null $teamId = null): static
    {
        $roleModel = config('permission.models.role', Role::class);
        $ids = $roleModel::query()->whereIn('slug', $roles)->pluck('id')->all();

        $this->scopePivotByTeam($this->roles(), $teamId)
            ->syncWithPivotValues($ids, ['team_id' => $teamId]);

        app('permission')->clear($this);

        return $this;
    }

    public function syncRoles(array $roles, int|string|null $teamId = null): static
    {
        return $this->rolesSync($roles, $teamId);
    }

    public function removeRole(string|array $roles, int|string|null $teamId = null): static
    {
        $roleModel = config('permission.models.role', Role::class);
        $ids = $roleModel::query()->whereIn('slug', (array) $roles)->pluck('id');

        $this->scopePivotByTeam($this->roles(), $teamId)->detach($ids);

        app('permission')->clear($this);

        return $this;
    }

    public function givePermissionTo(string|array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $ids = collect((array) $permissions)->map(fn ($p) => $permissionModel::ensure($p)->id);

        $query = $this->scopePivotByTeam($this->directPermissions(), $teamId);
        $query->syncWithoutDetaching(
            $ids->mapWithKeys(fn ($id) => [$id => ['team_id' => $teamId]])->all()
        );

        app('permission')->clear($this);

        return $this;
    }

    public function revokePermissionTo(string|array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $slugs = collect((array) $permissions)
            ->map(fn ($p) => Str::of((string) $p)->trim()->lower()->toString())
            ->all();

        $ids = $permissionModel::query()->whereIn('slug', $slugs)->pluck('id');

        $this->scopePivotByTeam($this->directPermissions(), $teamId)->detach($ids);

        app('permission')->clear($this);

        return $this;
    }

    public function syncPermissions(array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $ids = collect($permissions)->map(fn ($p) => $permissionModel::ensure($p)->id)->all();

        $this->scopePivotByTeam($this->directPermissions(), $teamId)
            ->syncWithPivotValues($ids, ['team_id' => $teamId]);

        app('permission')->clear($this);

        return $this;
    }

    public function hasRole(string $role): bool
    {
        return app('permission')->hasRole($this, $role);
    }

    public function hasAnyRole(array $roles): bool
    {
        return app('permission')->hasAnyRole($this, $roles);
    }

    public function hasAllRoles(array $roles): bool
    {
        return app('permission')->hasAllRoles($this, $roles);
    }

    public function hasPermission(string $permission): bool
    {
        return app('permission')->check($this, $permission);
    }

    public function canPermission(string $permission): bool
    {
        return $this->hasPermission($permission);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        return app('permission')->any($this, $permissions);
    }

    public function hasAllPermissions(array $permissions): bool
    {
        return app('permission')->all($this, $permissions);
    }

    public function permissionSlugs(): array
    {
        return app('permission')->permissions($this);
    }

    public function roleSlugs(): array
    {
        return app('permission')->roles($this);
    }

    public function isSuperAdmin(): bool
    {
        return app('permission')->hasRole($this, config('permission.super_admin.role', 'super-admin'));
    }

    protected function scopePivotByTeam(BelongsToMany $relation, int|string|null $teamId): BelongsToMany
    {
        return $teamId === null
            ? $relation->wherePivotNull('team_id')
            : $relation->wherePivot('team_id', $teamId);
    }
}
