<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Errors grouped by fingerprint (sha1 of class, file and line), shown on
 * System → Errors and in the daily digest. Messages and samples are masked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_errors', function (Blueprint $table): void {
            $table->id();
            $table->string('fingerprint', 40)->unique();
            $table->string('class');
            $table->string('message', 1000);
            $table->string('file', 500);
            $table->unsignedInteger('line');
            $table->unsignedBigInteger('count')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at')->index();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('reopened_at')->nullable();
            $table->jsonb('sample')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_errors');
    }
};
