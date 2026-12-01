<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * People of a partner (PTR-08, ADR-038): one partner role each, held through
 * role_id (a role with context partner), never through model_has_roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->text('status')->default('active');
            $table->boolean('all_locations')->default(true);
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['partner_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE partner_user ADD CONSTRAINT partner_user_status_check CHECK (status IN ('active', 'removed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_user');
    }
};
