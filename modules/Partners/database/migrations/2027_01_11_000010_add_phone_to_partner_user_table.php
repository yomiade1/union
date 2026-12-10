<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The phone a cashier signs in with by text code (S5.09, ADR-048). Held on the
 * partner_user row, not on the account, so it never meets a member's phone.
 * One phone per partner; phone_hash is PhoneNumber::hash().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_user', function (Blueprint $table): void {
            $table->string('phone_e164', 16)->nullable();
            $table->char('phone_hash', 64)->nullable();
            $table->index('phone_hash');
        });

        DB::statement('CREATE UNIQUE INDEX partner_user_partner_phone_unique ON partner_user (partner_id, phone_hash) WHERE phone_hash IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS partner_user_partner_phone_unique');
        Schema::table('partner_user', function (Blueprint $table): void {
            $table->dropIndex(['phone_hash']);
            $table->dropColumn(['phone_e164', 'phone_hash']);
        });
    }
};
