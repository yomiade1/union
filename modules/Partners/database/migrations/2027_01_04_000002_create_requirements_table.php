<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Requirements of a set (S4.08, ADR-039). Labels and reasons per locale; empty
 * means the lang lines partners.requirements.defaults.{key}.label|why. `rules`
 * is checked per type by RequirementRules. A key and type never change: a
 * requirement is retired and a new one added.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirements', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('requirement_set_id')->constrained('requirement_sets')->cascadeOnDelete();
            $table->string('key', 60);
            $table->text('group');
            $table->text('type');
            $table->jsonb('label')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('why')->default(new Expression("'{}'::jsonb"));
            $table->smallInteger('minutes')->default(2);
            $table->boolean('blocking')->default(true);
            $table->boolean('waivable')->default(false);
            $table->boolean('auto_pass')->default(false);
            $table->boolean('expires')->default(false);
            $table->string('help_key', 120)->nullable();
            $table->jsonb('rules')->default(new Expression("'{}'::jsonb"));
            $table->integer('sort')->default(0);
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_key_check CHECK (key ~ '^[a-z][a-z0-9_]*$')");
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_group_check CHECK (\"group\" IN ('business', 'proof', 'paid', 'brand', 'deal', 'team', 'agreement'))");
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_type_check CHECK (type IN ('field', 'question', 'training', 'document', 'check', 'bank_account', 'brand', 'locations', 'agreement'))");
        DB::statement('ALTER TABLE requirements ADD CONSTRAINT requirements_minutes_check CHECK (minutes BETWEEN 1 AND 120)');
        DB::statement('CREATE UNIQUE INDEX requirements_set_key_unique ON requirements (requirement_set_id, key) WHERE retired_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('requirements');
    }
};
