<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $userModel = config('permission.user_model');
        $users = ($userModel && class_exists($userModel)) ? (new $userModel())->getTable() : 'users';

        Schema::create(config('permission.tables.user_roles', 'user_roles'), function (Blueprint $table) use ($users) {
            $table->foreignId('user_id')->constrained($users)->cascadeOnDelete();
            $table->foreignId('role_id')->constrained(config('permission.tables.roles', 'roles'))->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained(config('permission.tables.teams', 'teams'))->cascadeOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('permission.tables.user_roles', 'user_roles'));
    }
};
