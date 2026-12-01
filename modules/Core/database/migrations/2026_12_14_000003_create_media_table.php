<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every stored file has a row: where it is, what it is for, who owns it and when
 * it goes (ADR-033, ARCHITECTURE §11). Rows are reached only through their owner,
 * so the table is not organisation-scoped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('disk', 40);
            $table->text('path');
            $table->string('mime', 100);
            $table->bigInteger('size');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->jsonb('variants')->default(new Expression("'{}'::jsonb"));
            $table->string('purpose', 40);
            $table->string('owner_type', 100)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->text('visibility')->default('private');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->index(['owner_type', 'owner_id']);
        });

        DB::statement("ALTER TABLE media ADD CONSTRAINT media_visibility_check CHECK (visibility IN ('private', 'public'))");
        DB::statement('CREATE INDEX media_expires_at_index ON media (expires_at) WHERE expires_at IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
