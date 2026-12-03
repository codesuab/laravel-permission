<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $userModel = config('permission.user_model');
        $users = ($userModel && class_exists($userModel)) ? (new $userModel())->getTable() : 'users';

        Schema::create(config('permission.tables.teams', 'teams'), function (Blueprint $table) use ($users) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('owner_id')->nullable()->constrained($users)->nullOnDelete();
            $table->json('meta')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('permission.tables.teams', 'teams'));
    }
};
