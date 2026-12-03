<?php

namespace Codesuab\Permission\Tests\Feature;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Codesuab\Permission\Tests\TestCase;

class PermissionAndRoleTest extends TestCase
{
    public function test_permission_ensure_sets_slug_name_and_group_correctly(): void
    {
        $view = Permission::ensure(' Users.View ');
        $nested = Permission::ensure('billing.invoices.refund');
        $wildcard = Permission::ensure('*');

        $this->assertSame('users.view', $view->slug);
        $this->assertSame('Users View', $view->name);
        $this->assertSame('users', $view->group);

        $this->assertSame('billing.invoices.refund', $nested->slug);
        $this->assertSame('billing', $nested->group);

        $this->assertSame('*', $wildcard->slug);
        $this->assertNull($wildcard->group);
    }

    public function test_role_allow_deny_sync_and_wildcard_matching(): void
    {
        $role = Role::createRole('Manager');
        $role->allow(['users.view', 'users.create', 'posts.*']);

        $this->assertTrue($role->hasPermission('users.view'));
        $this->assertTrue($role->hasPermission('posts.delete'));
        $this->assertFalse($role->hasPermission('users.delete'));

        $role->deny('users.create');
        $this->assertFalse($role->hasPermission('users.create'));
        $this->assertTrue($role->hasPermission('users.view'));

        $role->syncPermissions(['billing.view']);
        $this->assertTrue($role->hasPermission('billing.view'));
        $this->assertFalse($role->hasPermission('users.view'));
        $this->assertFalse($role->hasPermission('posts.view'));
    }

    public function test_user_roles_direct_permissions_and_cache_invalidation(): void
    {
        config()->set('permission.cache.enabled', true);

        $user = $this->createUser('Alice');
        $editor = Role::createRole('editor')->allow(['posts.view', 'posts.create']);

        $user->assignRole('editor');
        $this->assertTrue($user->hasRole('editor'));
        $this->assertTrue($user->hasPermission('posts.view'));
        $this->assertFalse($user->hasPermission('posts.delete'));

        // Warm cache, then update role permissions
        $editor->allow('posts.delete');
        $this->assertTrue($user->hasPermission('posts.delete'));

        // Direct permissions
        $user->givePermissionTo('reports.export');
        $this->assertTrue($user->hasPermission('reports.export'));
        $this->assertTrue($user->hasAnyPermission(['missing.perm', 'reports.export']));
        $this->assertTrue($user->hasAllPermissions(['posts.view', 'reports.export']));

        // Clear permission users cache directly
        $exportPerm = Permission::query()->where('slug', 'reports.export')->firstOrFail();
        $user->revokePermissionTo('reports.export');
        app('permission')->clearPermissionUsers($exportPerm->id);
        $this->assertFalse($user->hasPermission('reports.export'));

        // Inactive role should not grant permissions
        $editor->update(['is_active' => false]);
        app('permission')->clearRole($editor);
        $this->assertFalse($user->hasRole('editor'));
        $this->assertFalse($user->hasPermission('posts.view'));
    }

    public function test_super_admin_bypasses_all_permission_checks(): void
    {
        $user = $this->createUser('Root');
        Role::createRole('super-admin');
        $user->assignRole('super-admin');

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->hasRole('*'));
        $this->assertTrue($user->hasPermission('anything.secret'));
    }
}
