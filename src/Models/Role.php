<?php

namespace Codesuab\Permission\Models;

use Codesuab\Permission\Authorization\PermissionManager;
use Codesuab\Permission\Contracts\RoleContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Role extends Model implements RoleContract
{
    protected $guarded = [];

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.models.permission', Permission::class),
            config('permission.tables.role_permissions', 'role_permissions')
        )->withPivot('team_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            config('permission.user_model'),
            config('permission.tables.user_roles', 'user_roles')
        )->withPivot('team_id')->withTimestamps();
    }

    public static function createRole(string $name): static
    {
        return static::firstOrCreate(
            ['slug' => Str::slug($name)],
            [
                'name' => $name,
                'is_active' => true,
                'is_system' => false,
            ]
        );
    }

    public function allow(string|array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $ids = collect((array) $permissions)->map(fn ($p) => $permissionModel::ensure($p)->id);

        $query = $this->scopePivotByTeam($this->permissions(), $teamId);
        $query->syncWithoutDetaching(
            $ids->mapWithKeys(fn ($id) => [$id => ['team_id' => $teamId]])->all()
        );

        app('permission')->clearRole($this);

        return $this;
    }

    public function deny(string|array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $slugs = collect((array) $permissions)
            ->map(fn ($p) => Str::of((string) $p)->trim()->lower()->toString())
            ->all();

        $ids = $permissionModel::query()->whereIn('slug', $slugs)->pluck('id');

        $this->scopePivotByTeam($this->permissions(), $teamId)->detach($ids);

        app('permission')->clearRole($this);

        return $this;
    }

    public function syncPermissions(array $permissions, int|string|null $teamId = null): static
    {
        $permissionModel = config('permission.models.permission', Permission::class);
        $ids = collect($permissions)->map(fn ($p) => $permissionModel::ensure($p)->id)->all();

        $this->scopePivotByTeam($this->permissions(), $teamId)
            ->syncWithPivotValues($ids, ['team_id' => $teamId]);

        app('permission')->clearRole($this);

        return $this;
    }

    public function hasPermission(string $permission, int|string|null $teamId = null): bool
    {
        $query = $this->permissions();

        if (config('permission.teams.enabled', true)) {
            $pivotColumn = $query->qualifyPivotColumn('team_id');

            if ($teamId === null) {
                $query->whereNull($pivotColumn);
            } elseif (config('permission.teams.global_permissions', true)) {
                $query->where(fn ($q) => $q->where($pivotColumn, $teamId)->orWhereNull($pivotColumn));
            } else {
                $query->where($pivotColumn, $teamId);
            }
        }

        foreach ($query->pluck('slug') as $granted) {
            if (PermissionManager::matches($granted, $permission)) {
                return true;
            }
        }

        return false;
    }

    protected function scopePivotByTeam(BelongsToMany $relation, int|string|null $teamId): BelongsToMany
    {
        return $teamId === null
            ? $relation->wherePivotNull('team_id')
            : $relation->wherePivot('team_id', $teamId);
    }
}
