<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One row per browser a member has signed in on (MEM-11, ADR-026). The device
 * and token cookie values are stored only as keyed hashes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('device_hash', 64);
            $table->char('token_hash', 64)->nullable();
            $table->text('kind');
            $table->text('label')->nullable();
            $table->ipAddress('last_ip')->nullable();
            $table->text('last_place')->nullable();
            $table->timestampTz('trusted_until')->nullable();
            $table->timestampTz('last_seen_at');
            $table->timestampTz('signed_out_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'device_hash']);
            $table->index(['user_id', 'signed_out_at']);
        });

        DB::statement("ALTER TABLE devices ADD CONSTRAINT devices_kind_check CHECK (kind IN ('android', 'iphone', 'ipad', 'windows', 'mac', 'linux', 'other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
