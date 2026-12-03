# Changelog

All notable changes to `codesuab/laravel-permission` will be documented in this file.

## [v1.0.1] - 2026-12-03

### Fixed
- **Artisan Command Registration**: Registered `permission:install`, `permission:make`, `permission:seed`, and `permission:sync-routes` in `PermissionServiceProvider` so all package Artisan commands work out of the box.
- **Install & Sync Commands**: Added optional `--seed` support and `--force` forwarding to `migrate` in `permission:install`; deduplicated CRUD permission generation in `permission:sync-routes`; respected configured model classes across all commands.
- **Permission Grouping**: Fixed `Permission::ensure()` (`Str::before($slug.'.', $slug)` previously returned an empty string) so `group` is properly extracted from dot-notated slugs (e.g. `users.view` -> `users`, `*` -> `null`).
- **Team Isolation & Multi-Tenancy**:
  - Prevented team-scoped roles and permissions from leaking into global (`team_id = null`) checks when `teams.enabled` is `true`.
  - Fixed `Role::allow()`, `HasPermissions::assignRole()`, and `HasPermissions::givePermissionTo()` overwriting existing team pivot rows when assigning the same role or permission across multiple teams.
  - Fixed `Role::syncPermissions()` omitting `team_id` pivot values when syncing team permissions.
  - Replaced invalid `wherePivot` / `orWherePivotNull` calls inside `whereHas()` and `where()` closures (`PermissionManager`, `Role::hasPermission()`, `AclMatrix`) that threw `BadMethodCallException` under team contexts.
  - Respected `config('permission.teams.global_permissions')` and the user model's `current_team_id` attribute.
  - Updated `TeamMiddleware` to accept custom route parameters (e.g. `->team('organization')`) and restore previous `TeamContext` after each request.
  - Updated `team_permission()` helper to restore previous `TeamContext` after evaluation.
- **Route Macros & Middleware**: Registered `permission`, `canAll`, `role`, `roleAll`, and `team` macros directly on `Illuminate\Routing\Route` instead of the `Route` facade (`Router`) so chained route macros work as documented.
- **Gate / Policy Integration**: Made `PolicyPermission::check()` user parameter nullable so guest `Gate::allows()` checks return `null` instead of throwing a `TypeError`.
- **Cache Invalidation**: Added per-user cache versioning so `PermissionManager::clear()` invalidates all team-scoped permission caches for a user, and updated `clearPermissionUsers()` to clear users holding direct permissions as well as role permissions.
- **Blade & Inertia**: Flattened variadic/array arguments in `@anypermission`, `@allpermissions`, `@anyrole`, and `@allroles` Blade directives; ensured `InertiaShare` includes `'*'` for super-admins and resolves `currentTeamId()`.
- **Migrations**: Added safe fallback resolution for the configured `user_model` table name.

### Added
- Orchestra Testbench and PHPUnit integration test suite covering Artisan commands, permissions, roles, wildcards, cache invalidation, multi-team isolation, route macros, middleware, Gate/Policy integration, Blade directives, helpers, and `AclMatrix`.

## [v1.0.0] - 2026-09-10

### Added
- Initial release of `codesuab/laravel-permission` with RBAC + ACL, wildcard permissions, Gate/Policy integration, Blade directives, Inertia React support, teams/multi-tenancy, route macros, and ACL matrix.
