<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Taxonomy terms (S4.01, ADR-037): partner types, partner categories and later
 * offer categories and tags. The taxonomy is a column, not a table. Modules
 * declare default terms in their manifests and terms:sync adds the missing
 * ones. Platform data: not scoped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('taxonomy', 40);
            $table->string('slug', 80);
            $table->jsonb('name');
            $table->foreignId('parent_id')->nullable()->constrained('terms')->restrictOnDelete();
            $table->integer('sort')->default(0);
            $table->string('icon', 40)->nullable();
            $table->boolean('active')->default(true);
            $table->jsonb('meta')->default(new Expression("'{}'::jsonb"));
            $table->timestampsTz();

            $table->unique(['taxonomy', 'slug']);
            $table->index(['taxonomy', 'active', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms');
    }
};
