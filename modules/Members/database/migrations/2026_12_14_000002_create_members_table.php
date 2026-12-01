<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One member record per person (MEM-02, ADR-030). The staff number is stored
 * encrypted and as a keyed hash per union; two confirmed members of one union
 * can never share it. Member numbers come from member_no_seq.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('union_id')->constrained('organisations')->restrictOnDelete();
            $table->string('member_no', 24)->nullable()->unique();
            $table->char('card_no', 16)->nullable()->unique();
            $table->text('staff_no')->nullable();
            $table->char('staff_no_hash', 64)->nullable();
            $table->string('surname', 80)->nullable();
            $table->text('status')->default('pending');
            $table->timestampTz('verified_at')->nullable();
            $table->text('verified_method')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recheck_due_at')->nullable();
            $table->jsonb('meta')->default(new Expression("'{}'::jsonb"));
            $table->timestampsTz();

            $table->index(['union_id', 'status']);
            $table->index(['organisation_id', 'status']);
        });

        DB::statement("ALTER TABLE members ADD CONSTRAINT members_status_check CHECK (status IN ('pending', 'verified', 'rejected', 'lapsed', 'retired'))");
        DB::statement("ALTER TABLE members ADD CONSTRAINT members_verified_method_check CHECK (verified_method IN ('list_match', 'payslip', 'recheck', 'manual'))");
        DB::statement("CREATE INDEX members_recheck_due_at_index ON members (recheck_due_at) WHERE status IN ('verified', 'retired')");
        DB::statement("CREATE UNIQUE INDEX members_union_staff_no_hash_unique ON members (union_id, staff_no_hash) WHERE status IN ('verified', 'retired')");
        // Owned by the column, so dropping the table (migrate:fresh, db:wipe) drops the sequence too.
        DB::statement('CREATE SEQUENCE member_no_seq START 100001 OWNED BY members.member_no');
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
        DB::statement('DROP SEQUENCE IF EXISTS member_no_seq');
    }
};
