<?php

namespace Codesuab\Permission\Tests;

use Codesuab\Permission\PermissionServiceProvider;
use Codesuab\Permission\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            PermissionServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('cache.default', 'array');
        $app['config']->set('permission.user_model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->unsignedBigInteger('current_team_id')->nullable();
                $table->timestamps();
            });
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function createUser(string $name = 'User', ?string $email = null): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email ?? strtolower(str_replace(' ', '.', $name)).'.'.uniqid().'@example.com',
        ]);
    }
}
