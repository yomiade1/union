<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The exact tasks and business fields a reviewer asked a partner to change
 * (S5.06, PTR-07, ADR-046), each with a note for the partner. Open until the
 * partner changes the item (resolved_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_review_id')->constrained('partner_reviews')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->text('target');
            $table->string('key', 60);
            $table->string('note', 500);
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['partner_id', 'resolved_at']);
        });

        DB::statement("ALTER TABLE review_requests ADD CONSTRAINT review_requests_target_check CHECK (target IN ('task', 'field'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('review_requests');
    }
};
