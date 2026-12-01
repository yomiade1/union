<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * "Join your team's account" (S4.07, PARTNERS §5 Stage 1): someone who applied
 * for a business that is already a partner asks its owners to add them. The
 * email is encrypted, with a keyed hash for the one-pending-request rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_access_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('email');
            $table->char('email_hash', 64);
            $table->text('status')->default('pending');
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestampsTz();

            $table->index(['partner_id', 'status']);
        });

        DB::statement("ALTER TABLE partner_access_requests ADD CONSTRAINT partner_access_requests_status_check CHECK (status IN ('pending', 'approved', 'declined'))");
        DB::statement("CREATE UNIQUE INDEX partner_access_requests_pending_unique ON partner_access_requests (partner_id, email_hash) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_access_requests');
    }
};
