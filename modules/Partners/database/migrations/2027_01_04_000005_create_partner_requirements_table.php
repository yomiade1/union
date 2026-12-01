<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One row per partner and requirement key (S4.10, ADR-039): the task's state
 * on the setup checklist. Rows are never deleted when sets change; `applies`
 * goes false instead. `value` is encrypted (answers and task data with no
 * partner column). The check FK is added with partner_checks (S4.14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_requirements', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('requirement_key', 60);
            $table->foreignId('requirement_id')->nullable()->constrained('requirements')->nullOnDelete();
            $table->text('status')->default('missing');
            $table->text('value')->nullable();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->unsignedBigInteger('check_id')->nullable();
            $table->boolean('fallback')->default(false);
            $table->date('expires_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('early_review_at')->nullable();
            $table->smallInteger('reminded_days')->nullable();
            $table->boolean('applies')->default(true);
            $table->timestampsTz();

            $table->unique(['partner_id', 'requirement_key']);
            $table->index(['status', 'expires_at']);
        });

        DB::statement("ALTER TABLE partner_requirements ADD CONSTRAINT partner_requirements_status_check CHECK (status IN ('missing', 'submitted', 'passed', 'failed', 'expired', 'waived'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_requirements');
    }
};
