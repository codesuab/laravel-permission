<?php

namespace Codesuab\Permission\Authorization;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Codesuab\Permission\Support\TeamContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;

class PermissionManager
{
    public function team(int|string|null $id): static
    {
        app(TeamContext::class)->set($id);

        return $this;
    }

    public function currentTeamId(?Authenticatable $user = null): ?int
    {
        if (! config('permission.teams.enabled', true)) {
            return null;
        }

        $contextId = app(TeamContext::class)->id();
        if ($contextId !== null) {
            return $contextId;
        }

        if ($user !== null) {
            $attr = config('permission.teams.current_team_attribute', 'current_team_id');
            if (isset($user->{$attr}) && $user->{$attr} !== '') {
                return (int) $user->{$attr};
            }
        }

        return null;
    }

    public function check(?Authenticatable $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        foreach ($this->permissions($user) as $granted) {
            if (static::matches($granted, $permission)) {
                return true;
            }
        }

        return false;
    }

    public function any(?Authenticatable $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->check($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    public function all(?Authenticatable $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $this->check($user, $permission)) {
                return false;
            }
        }

        return true;
    }

    public function hasRole(?Authenticatable $user, string $role): bool
    {
        if (! $user) {
            return false;
        }

        if ($role === '*' && $this->isSuperAdmin($user)) {
            return true;
        }

        return $this->hasRoleDirectly($user, $role);
    }

    public function hasAnyRole(?Authenticatable $user, array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($user, $role)) {
                return true;
            }
        }

        return false;
    }

    public function hasAllRoles(?Authenticatable $user, array $roles): bool
    {
        foreach ($roles as $role) {
            if (! $this->hasRole($user, $role)) {
                return false;
            }
        }

        return true;
    }

    public function permissions(Authenticatable $user): array
    {
        if (! config('permission.cache.enabled')) {
            return $this->resolvePermissions($user);
        }

        return $this->cache()->remember(
            $this->cacheKey($user),
            config('permission.cache.ttl', 3600),
            fn () => $this->resolvePermissions($user)
        );
    }

    public function roles(Authenticatable $user): array
    {
        $roleTable = $this->roleTable();

        return $this->roleQuery($user)
            ->where($roleTable.'.is_active', true)
            ->pluck($roleTable.'.slug')
            ->unique()
            ->values()
            ->all();
    }

    public function clear(?Authenticatable $user): void
    {
        if (! $user || ! config('permission.cache.enabled')) {
            return;
        }

        $cache = $this->cache();
        $versionKey = $this->userVersionKey($user);
        $nextVersion = ((int) $cache->get($versionKey, 0)) + 1;

        $cache->forever($versionKey, $nextVersion);
        $cache->forget($this->cacheKey($user));
    }

    public function clearRole(Role $role): void
    {
        $role->users()->get()->each(fn ($u) => $this->clear($u));
    }

    public function clearPermissionUsers(int $permissionId): void
    {
        $roleModel = config('permission.models.role', Role::class);
        $roles = $roleModel::query()
            ->whereHas('permissions', fn ($q) => $q->whereKey($permissionId))
            ->with('users')
            ->get();

        foreach ($roles as $role) {
            $role->users->each(fn ($u) => $this->clear($u));
        }

        $permissionModel = config('permission.models.permission', Permission::class);
        $permission = $permissionModel::query()->with('users')->find($permissionId);
        if ($permission) {
            $permission->users->each(fn ($u) => $this->clear($u));
        }
    }

    public function isSuperAdmin(Authenticatable $user): bool
    {
        return config('permission.super_admin.enabled', true)
            && $this->hasRoleDirectly($user, config('permission.super_admin.role', 'super-admin'));
    }

    public static function matches(string $granted, string $requested): bool
    {
        if ($granted === '*' || $granted === $requested) {
            return true;
        }

        if (! str_contains($granted, '*') && ! str_contains($granted, '?')) {
            return false;
        }

        $pattern = '/^'.str_replace(['\\*', '\\?'], ['.*', '.'], preg_quote($granted, '/')).'$/';

        return (bool) preg_match($pattern, $requested);
    }

    protected function roleQuery(Authenticatable $user): BelongsToMany
    {
        $query = $user->roles();

        if (config('permission.teams.enabled', true)) {
            $this->applyTeamScopeToRelation(
                $query,
                $this->currentTeamId($user),
                (bool) config('permission.teams.global_permissions', true)
            );
        }

        return $query;
    }

    protected function resolvePermissions(Authenticatable $user): array
    {
        $roleTable = $this->roleTable();
        $roleIds = $this->roleQuery($user)
            ->where($roleTable.'.is_active', true)
            ->pluck($roleTable.'.id');

        $team = $this->currentTeamId($user);
        $teamsEnabled = (bool) config('permission.teams.enabled', true);
        $globalEnabled = (bool) config('permission.teams.global_permissions', true);

        $rolePermSlugs = collect();

        if ($roleIds->isNotEmpty()) {
            $permissionTable = $this->permissionTable();
            $rolePermissionsTable = config('permission.tables.role_permissions', 'role_permissions');

            $rolePermSlugs = $this->permissionQuery()
                ->whereIn($permissionTable.'.id', function (QueryBuilder $sub) use ($rolePermissionsTable, $roleIds, $teamsEnabled, $globalEnabled, $team) {
                    $sub->select('permission_id')
                        ->from($rolePermissionsTable)
                        ->whereIn('role_id', $roleIds);

                    if ($teamsEnabled) {
                        $this->applyTeamScopeToQuery($sub, 'team_id', $team, $globalEnabled);
                    }
                })
                ->pluck('slug');
        }

        $direct = $user->directPermissions();
        if ($teamsEnabled) {
            $this->applyTeamScopeToRelation($direct, $team, $globalEnabled);
        }

        return $rolePermSlugs
            ->merge($direct->pluck('slug'))
            ->unique()
            ->values()
            ->all();
    }

    protected function applyTeamScopeToRelation(BelongsToMany $relation, ?int $team, bool $globalEnabled): void
    {
        $pivotColumn = $relation->qualifyPivotColumn('team_id');

        if ($team === null) {
            $relation->whereNull($pivotColumn);

            return;
        }

        if ($globalEnabled) {
            $relation->where(fn ($q) => $q->where($pivotColumn, $team)->orWhereNull($pivotColumn));

            return;
        }

        $relation->where($pivotColumn, $team);
    }

    protected function applyTeamScopeToQuery(QueryBuilder $query, string $column, ?int $team, bool $globalEnabled): void
    {
        if ($team === null) {
            $query->whereNull($column);

            return;
        }

        if ($globalEnabled) {
            $query->where(fn ($q) => $q->where($column, $team)->orWhereNull($column));

            return;
        }

        $query->where($column, $team);
    }

    protected function permissionQuery()
    {
        $model = config('permission.models.permission', Permission::class);

        return $model::query();
    }

    protected function roleTable(): string
    {
        $model = config('permission.models.role', Role::class);

        return (new $model())->getTable();
    }

    protected function permissionTable(): string
    {
        $model = config('permission.models.permission', Permission::class);

        return (new $model())->getTable();
    }

    protected function hasRoleDirectly(Authenticatable $user, string $role): bool
    {
        $roleTable = $this->roleTable();

        return $this->roleQuery($user)
            ->where($roleTable.'.slug', $role)
            ->where($roleTable.'.is_active', true)
            ->exists();
    }

    protected function userVersionKey(Authenticatable $user): string
    {
        return config('permission.cache.prefix', 'permission')
            .':user:'.$user->getAuthIdentifier().':version';
    }

    protected function cacheKey(Authenticatable $user): string
    {
        $version = (int) $this->cache()->get($this->userVersionKey($user), 0);

        return config('permission.cache.prefix', 'permission')
            .':user:'.$user->getAuthIdentifier()
            .':v'.$version
            .':team:'.($this->currentTeamId($user) ?? 'global');
    }

    protected function cache(): CacheRepository
    {
        $store = config('permission.cache.store');

        return $store ? Cache::store($store) : Cache::store();
    }
}
