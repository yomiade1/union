<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Referrals (MEM-07, THREAT-MODEL T15): one row per referred person, ever. The
 * reward is recorded as an amount only; M6 posts it to both wallets through the
 * ledger and fills reward_tx_id (no foreign key until the ledger exists).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('referrer_member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('status')->default('joined');
            $table->text('void_reason')->nullable();
            $table->bigInteger('reward_kobo');
            $table->bigInteger('reward_tx_id')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampsTz();

            $table->index(['referrer_member_id', 'status', 'created_at']);
        });

        DB::statement("ALTER TABLE referrals ADD CONSTRAINT referrals_status_check CHECK (status IN ('joined', 'confirmed', 'rewarded', 'void'))");
        DB::statement("ALTER TABLE referrals ADD CONSTRAINT referrals_void_reason_check CHECK (void_reason IN ('same_device', 'cap', 'referrer_ended', 'account_deleted'))");
        DB::statement('ALTER TABLE referrals ADD CONSTRAINT referrals_reward_kobo_check CHECK (reward_kobo >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
