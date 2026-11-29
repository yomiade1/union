<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Stored setting values per scope and their revisions (docs/CONFIGURATION.md §2–3).
 * Defaults live in code; a row exists only once a value has been saved.
 * updated_by and changed_by get their users foreign keys with staff identity (S1.10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key');
            $table->string('scope_type', 16);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->jsonb('value');
            $table->boolean('locked')->default(false);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampTz('orphaned_at')->nullable();
            $table->timestampsTz();

            $table->unique(['key', 'scope_type', 'scope_id'])->nullsNotDistinct();
            $table->index(['scope_type', 'scope_id']);
        });

        Schema::create('setting_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('setting_id')->constrained('settings')->cascadeOnDelete();
            $table->jsonb('value');
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestampTz('created_at');

            $table->index(['setting_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_revisions');
        Schema::dropIfExists('settings');
    }
};
