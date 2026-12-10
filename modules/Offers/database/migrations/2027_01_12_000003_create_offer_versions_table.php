<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every version of a deal's member-facing columns (S5.10; S5.14 and S5.23
 * write them): the current one, a change waiting for review or for its notice
 * date, and the ones applied or declined.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->integer('version');
            $table->jsonb('snapshot');
            $table->text('status');
            $table->text('change')->nullable();
            $table->timestampTz('applies_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['offer_id', 'version']);
            $table->index('partner_id');
        });

        DB::statement("ALTER TABLE offer_versions ADD CONSTRAINT offer_versions_status_check CHECK (status IN ('current', 'pending', 'applied', 'declined'))");
        DB::statement("ALTER TABLE offer_versions ADD CONSTRAINT offer_versions_change_check CHECK (change IS NULL OR change IN ('better', 'worse', 'review', 'neutral'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_versions');
    }
};
