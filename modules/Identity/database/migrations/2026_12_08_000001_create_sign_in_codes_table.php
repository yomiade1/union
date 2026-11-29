<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Member sign-in codes (MEM-01, docs/SECURITY.md §1). Only a keyed hash of each
 * code is stored; rows are deleted after 24 hours (PurgeSignInCodes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_in_codes', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->char('phone_hash', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->char('code_hash', 64);
            $table->text('channel');
            $table->smallInteger('attempts')->default(0);
            $table->ipAddress('ip')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampsTz();

            $table->index(['phone_hash', 'id']);
            $table->index('created_at');
        });

        DB::statement("ALTER TABLE sign_in_codes ADD CONSTRAINT sign_in_codes_channel_check CHECK (channel IN ('sms', 'whatsapp'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_codes');
    }
};
