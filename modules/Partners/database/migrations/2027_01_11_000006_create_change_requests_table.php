<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Changes a live partner asked for that wait for staff (S5.07, PARTNERS §11,
 * ADR-047): business fields named by partners.changes.review_fields, or a
 * location in a new state. `fields` is an encrypted array of
 * {field: {before, after}}. One pending request per subject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->text('fields');
            $table->text('status')->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index('partner_id');
        });

        DB::statement("ALTER TABLE change_requests ADD CONSTRAINT change_requests_status_check CHECK (status IN ('pending', 'approved', 'declined', 'withdrawn'))");
        DB::statement("CREATE UNIQUE INDEX change_requests_pending_unique ON change_requests (subject_type, subject_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('change_requests');
    }
};
