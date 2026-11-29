<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The people of an organisation (union and branch admins). Their roles there are
 * in model_has_roles with that organisation_id (ADR-028).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 80)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();

            $table->unique(['organisation_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('org_user');
    }
};
