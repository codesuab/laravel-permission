<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create(config('permission.tables.role_permissions', 'role_permissions'), function (Blueprint $table) {
            $table->foreignId('role_id')->constrained(config('permission.tables.roles', 'roles'))->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained(config('permission.tables.permissions', 'permissions'))->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained(config('permission.tables.teams', 'teams'))->cascadeOnDelete();
            $table->index(['role_id', 'team_id']);
            $table->index(['permission_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('permission.tables.role_permissions', 'role_permissions'));
    }
};
