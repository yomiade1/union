<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One row of a processed member list (ADR-031): the staff number only as a keyed
 * hash per union, normalised names for exact or close matching, and the mapped
 * cells encrypted. No plain staff number anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_list_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_list_id')->constrained('member_lists')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->integer('row_number');
            $table->char('staff_no_hash', 64);
            $table->string('surname_norm', 80);
            $table->string('first_name_norm', 120)->nullable();
            $table->string('branch_ref', 120)->nullable();
            $table->boolean('retired')->default(false);
            $table->text('raw');
            $table->timestampsTz();

            $table->index(['member_list_id', 'staff_no_hash']);
            $table->index('organisation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_list_rows');
    }
};
