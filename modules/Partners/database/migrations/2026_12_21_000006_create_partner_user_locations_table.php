<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The locations a partner user works at when partner_user.all_locations is
 * false (staff per location, used from M5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_user_locations', function (Blueprint $table): void {
            $table->foreignId('partner_user_id')->constrained('partner_user')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('partner_locations')->cascadeOnDelete();

            $table->primary(['partner_user_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_user_locations');
    }
};
