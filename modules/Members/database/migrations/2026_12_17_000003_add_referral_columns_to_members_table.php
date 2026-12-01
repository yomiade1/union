<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Referrals (S3.19): the member's own invite code (8 random Crockford base32
 * characters, set once, never a name or number) and who referred them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->char('referral_code', 8)->nullable()->unique();
            $table->foreignId('referred_by_member_id')->nullable()->constrained('members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referred_by_member_id');
            $table->dropColumn('referral_code');
        });
    }
};
