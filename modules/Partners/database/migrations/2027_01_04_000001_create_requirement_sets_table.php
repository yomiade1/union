<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Requirement sets (S4.08, PTR-02, ADR-039): what a partner must provide,
 * applied by partner type, tier, category and state (an empty list = any).
 * Every change bumps `version` and stores a revision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirement_sets', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->jsonb('applies_to')->default(new Expression('\'{"types":[],"tiers":[],"categories":[],"states":[]}\'::jsonb'));
            $table->integer('priority')->default(100);
            $table->integer('version')->default(1);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_sets');
    }
};
