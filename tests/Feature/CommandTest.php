<?php

namespace Codesuab\Permission\Tests\Feature;

use Codesuab\Permission\Models\Permission;
use Codesuab\Permission\Models\Role;
use Codesuab\Permission\Tests\Fixtures\PostController;
use Codesuab\Permission\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

class CommandTest extends TestCase
{
    protected function tearDown(): void
    {
        $publishedConfig = config_path('permission.php');
        if (File::exists($publishedConfig)) {
            File::delete($publishedConfig);
        }

        parent::tearDown();
    }

    public function test_permission_install_command_runs_successfully(): void
    {
        $publishedConfig = config_path('permission.php');
        if (File::exists($publishedConfig)) {
            File::delete($publishedConfig);
        }

        $this->artisan('permission:install', ['--force' => true])
            ->expectsOutputToContain('Laravel Permission installed.')
            ->assertSuccessful();

        $this->assertFileExists($publishedConfig);
    }

    public function test_permission_commands_are_registered_in_artisan(): void
    {
        $commands = \Illuminate\Support\Facades\Artisan::all();

        $this->assertArrayHasKey('permission:install', $commands);
        $this->assertArrayHasKey('permission:make', $commands);
        $this->assertArrayHasKey('permission:seed', $commands);
        $this->assertArrayHasKey('permission:sync-routes', $commands);
    }

    public function test_permission_install_with_seed_option_seeds_super_admin(): void
    {
        $this->artisan('permission:install', ['--force' => true, '--seed' => true])
            ->expectsOutputToContain('Super admin role ready.')
            ->expectsOutputToContain('Laravel Permission installed.')
            ->assertSuccessful();

        $role = Role::query()->where('slug', 'super-admin')->first();
        $this->assertNotNull($role);
        $this->assertTrue($role->is_system);
        $this->assertTrue($role->is_active);
        $this->assertTrue($role->hasPermission('anything.at.all'));
    }

    public function test_permission_make_command_creates_single_and_crud_permissions(): void
    {
        $this->artisan('permission:make', ['resources' => ['reports.export']])
            ->expectsOutputToContain('✓ reports.export')
            ->assertSuccessful();

        $this->assertDatabaseHas('permissions', [
            'slug' => 'reports.export',
            'group' => 'reports',
        ]);

        $this->artisan('permission:make', ['resources' => ['posts'], '--crud' => true])
            ->expectsOutputToContain('✓ posts.view')
            ->expectsOutputToContain('✓ posts.create')
            ->expectsOutputToContain('✓ posts.update')
            ->expectsOutputToContain('✓ posts.delete')
            ->assertSuccessful();

        foreach (['posts.view', 'posts.create', 'posts.update', 'posts.delete'] as $slug) {
            $this->assertDatabaseHas('permissions', [
                'slug' => $slug,
                'group' => 'posts',
            ]);
        }
    }

    public function test_permission_seed_command_creates_super_admin_role(): void
    {
        $this->artisan('permission:seed')
            ->expectsOutputToContain('Super admin role ready.')
            ->assertSuccessful();

        $this->assertDatabaseHas('permissions', ['slug' => '*']);
        $this->assertDatabaseHas('roles', [
            'slug' => 'super-admin',
            'is_system' => true,
            'is_active' => true,
        ]);

        $role = Role::query()->where('slug', 'super-admin')->firstOrFail();
        $this->assertTrue($role->hasPermission('users.delete'));
    }

    public function test_permission_sync_routes_command_creates_unique_crud_permissions(): void
    {
        Route::resource('posts', PostController::class);

        $this->artisan('permission:sync-routes')
            ->expectsOutputToContain('✓ post.view')
            ->expectsOutputToContain('✓ post.create')
            ->expectsOutputToContain('✓ post.update')
            ->expectsOutputToContain('✓ post.delete')
            ->assertSuccessful();

        $this->assertSame(4, Permission::query()->where('group', 'post')->count());
    }
}
