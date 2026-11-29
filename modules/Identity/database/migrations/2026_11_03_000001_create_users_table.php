<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Everyone who signs in (docs/DATA-MODEL.md, Identity). Staff sign in with
 * email and password plus an authenticator app; members use phone_e164 and
 * phone_hash from M2. Replaces the framework skeleton's users table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->text('type');
            $table->string('name');
            $table->string('phone_e164', 16)->nullable()->unique();
            $table->char('phone_hash', 64)->nullable()->index();
            $table->string('email')->nullable()->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('locale', 8)->default('en');
            $table->text('status');
            $table->string('app_pin_hash')->nullable();
            $table->text('theme')->default('auto');
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->rememberToken();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['type', 'status']);
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_type_check CHECK (type IN ('staff', 'member', 'partner', 'union'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('invited', 'active', 'suspended', 'deleted'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_theme_check CHECK (theme IN ('auto', 'light', 'dark'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
