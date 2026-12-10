<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What reviewers check, per requirement set (S5.01, ADR-046). Merged by key
 * like requirements; retired rather than deleted. Platform data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('requirement_set_id')->constrained('requirement_sets')->cascadeOnDelete();
            $table->string('key', 60);
            $table->jsonb('label');
            $table->jsonb('help')->default(new Expression("'{}'::jsonb"));
            $table->integer('sort')->default(0);
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE review_items ADD CONSTRAINT review_items_key_check CHECK (key ~ '^[a-z][a-z0-9_]*$')");
        DB::statement("ALTER TABLE review_items ADD CONSTRAINT review_items_label_check CHECK (jsonb_typeof(label->'en') = 'string' AND length(label->>'en') > 0)");
        DB::statement('CREATE UNIQUE INDEX review_items_set_key_unique ON review_items (requirement_set_id, key) WHERE retired_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('review_items');
    }
};
