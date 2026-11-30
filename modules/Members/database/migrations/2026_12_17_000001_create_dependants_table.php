<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Family members (MEM-05, ADR-035): people a confirmed member added by phone. Only
 * the phone's hash is kept. The user is set when that phone first signs in. One
 * phone is a live (invited or active) family member of one member only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dependants', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 80);
            $table->char('phone_hash', 64);
            $table->text('relation');
            $table->text('status')->default('invited');
            $table->timestampTz('invited_at');
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->text('removed_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['member_id', 'phone_hash']);
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE dependants ADD CONSTRAINT dependants_relation_check CHECK (relation IN ('spouse', 'child', 'parent', 'other'))");
        DB::statement("ALTER TABLE dependants ADD CONSTRAINT dependants_status_check CHECK (status IN ('invited', 'active', 'removed'))");
        DB::statement("ALTER TABLE dependants ADD CONSTRAINT dependants_removed_reason_check CHECK (removed_reason IN ('by_member', 'joined', 'member_ended'))");
        DB::statement("CREATE UNIQUE INDEX dependants_live_phone_unique ON dependants (phone_hash) WHERE status IN ('invited', 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('dependants');
    }
};
