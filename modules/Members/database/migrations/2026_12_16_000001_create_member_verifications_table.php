<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every attempt to prove membership and its decision (MEM-02, MEM-03, ADR-030).
 * A member has at most one open (review) attempt. Reasons are MatchReason or
 * RejectReason values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_verifications', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->text('method');
            $table->text('result');
            $table->text('reason')->nullable();
            $table->foreignId('member_list_row_id')->nullable()->constrained('member_list_rows')->nullOnDelete();
            $table->foreignId('evidence_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->index(['organisation_id', 'result', 'created_at']);
            $table->index(['member_id', 'created_at']);
        });

        DB::statement("ALTER TABLE member_verifications ADD CONSTRAINT member_verifications_method_check CHECK (method IN ('list_match', 'payslip', 'recheck', 'manual'))");
        DB::statement("ALTER TABLE member_verifications ADD CONSTRAINT member_verifications_result_check CHECK (result IN ('approved', 'review', 'rejected', 'withdrawn'))");
        DB::statement('ALTER TABLE member_verifications ADD CONSTRAINT member_verifications_reason_check CHECK (reason IN ('
            ."'matched', 'surname_close', 'surname_mismatch', 'first_name_mismatch', 'branch_mismatch', 'not_on_list', 'no_list', "
            ."'staff_no_in_use', 'retired_on_list', 'payslip', 'recheck_due', 'not_on_new_list', "
            ."'no_match', 'details_mismatch', 'payslip_unclear', 'not_member', 'recheck_expired'))");
        DB::statement("CREATE UNIQUE INDEX member_verifications_open_unique ON member_verifications (member_id) WHERE result = 'review'");
    }

    public function down(): void
    {
        Schema::dropIfExists('member_verifications');
    }
};
