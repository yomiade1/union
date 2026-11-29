<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * spatie/laravel-permission tables with organisation teams (config/permission.php).
 * organisation_id is nullable: null means platform-wide (organisations arrive in M2).
 * The package's composite primary keys cannot hold a null, so the pivots use a
 * unique index with NULLS NOT DISTINCT instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestampsTz();

            $table->unique(['name', 'guard_name']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organisation_id')->nullable()->index('roles_team_foreign_key_index');
            $table->string('name');
            $table->string('guard_name');
            $table->timestampsTz();

            $table->unique(['organisation_id', 'name', 'guard_name'])->nullsNotDistinct();
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('organisation_id')->nullable()->index('model_has_permissions_team_foreign_key_index');

            $table->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->unique(['organisation_id', 'permission_id', 'model_id', 'model_type'], 'model_has_permissions_unique')->nullsNotDistinct();
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('organisation_id')->nullable()->index('model_has_roles_team_foreign_key_index');

            $table->index(['model_id', 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->unique(['organisation_id', 'role_id', 'model_id', 'model_type'], 'model_has_roles_unique')->nullsNotDistinct();
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();

            $table->primary(['permission_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
