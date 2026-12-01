<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Bank accounts money is paid into (S4.17, ADR-043, THREAT-MODEL T12): owned
 * by a partner now (owner morph, so unions can use it later). The account
 * number is encrypted, with a keyed hash and the last 4 digits beside it; the
 * account name the bank gives and its match score; a bank letter when the
 * lookup could not run. One current account per owner (pending, verified or
 * review); a new one replaces it. The bank code is empty when the bank was
 * typed by hand (no bank list from the check provider).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('owner_type', 100);
            $table->unsignedBigInteger('owner_id');
            $table->string('bank_code', 10)->nullable();
            $table->string('bank_name', 100);
            $table->text('account_no');
            $table->char('account_no_hash', 64);
            $table->char('account_no_last4', 4);
            $table->string('account_name', 150)->nullable();
            $table->smallInteger('name_score')->nullable();
            $table->text('status')->default('pending');
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('check_id')->nullable()->constrained('partner_checks')->nullOnDelete();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('provider_recipient_ref', 100)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['owner_type', 'owner_id', 'id']);
            $table->index('account_no_hash');
        });

        DB::statement("ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_status_check CHECK (status IN ('pending', 'verified', 'review', 'failed', 'replaced'))");
        DB::statement('ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_score_check CHECK (name_score IS NULL OR name_score BETWEEN 0 AND 100)');
        DB::statement("ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_last4_check CHECK (account_no_last4 ~ '^[0-9]{4}$')");
        DB::statement("CREATE UNIQUE INDEX bank_accounts_one_current ON bank_accounts (owner_type, owner_id) WHERE status IN ('pending', 'verified', 'review')");
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
