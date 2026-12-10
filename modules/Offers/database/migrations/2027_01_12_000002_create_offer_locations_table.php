<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The shops a deal runs at when offers.all_locations is false (S5.10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_locations', function (Blueprint $table): void {
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('partner_locations')->cascadeOnDelete();
            $table->primary(['offer_id', 'location_id']);
            $table->index('location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_locations');
    }
};
