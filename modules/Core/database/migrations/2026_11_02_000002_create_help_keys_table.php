<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('module');
            $table->string('surface')->nullable();
            $table->string('description')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_keys');
    }
};
