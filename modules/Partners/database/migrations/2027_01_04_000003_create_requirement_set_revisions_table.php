<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One snapshot per version of a requirement set (S4.08, ADR-039): the set and
 * its unretired requirements as they were after the change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requirement_set_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requirement_set_id')->constrained('requirement_sets')->cascadeOnDelete();
            $table->integer('version');
            $table->jsonb('snapshot');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['requirement_set_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_set_revisions');
    }
};
