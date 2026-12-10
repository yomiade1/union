<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One review round per send for review (S5.01, ADR-046): due time, reviewer,
 * checklist answers and the decision. At most one open round per partner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_reviews', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->smallInteger('round');
            $table->text('status')->default('open');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('sla_due_at');
            $table->timestampTz('reminded_at')->nullable();
            $table->jsonb('checklist')->default(new Expression("'{}'::jsonb"));
            $table->text('decision')->nullable();
            $table->text('reason')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('first_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('first_approved_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->unique(['partner_id', 'round']);
            $table->index(['status', 'sla_due_at']);
            $table->index(['reviewer_id', 'status']);
        });

        DB::statement("ALTER TABLE partner_reviews ADD CONSTRAINT partner_reviews_status_check CHECK (status IN ('open', 'decided', 'withdrawn'))");
        DB::statement("ALTER TABLE partner_reviews ADD CONSTRAINT partner_reviews_decision_check CHECK (decision IS NULL OR decision IN ('approved', 'changes_requested', 'rejected'))");
        DB::statement("ALTER TABLE partner_reviews ADD CONSTRAINT partner_reviews_reason_check CHECK (reason IS NULL OR reason IN ('not_eligible', 'could_not_confirm', 'restricted', 'duplicate', 'incomplete', 'other'))");
        DB::statement('ALTER TABLE partner_reviews ADD CONSTRAINT partner_reviews_message_check CHECK (message IS NULL OR length(message) <= 2000)');
        DB::statement('ALTER TABLE partner_reviews ADD CONSTRAINT partner_reviews_round_check CHECK (round >= 1)');
        DB::statement("CREATE UNIQUE INDEX partner_reviews_one_open ON partner_reviews (partner_id) WHERE status = 'open'");
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_reviews');
    }
};
