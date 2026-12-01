<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One row per identity check run for a partner (S4.14, ADR-040): the driver,
 * a keyed hash of the input (never the number), the status, the normalised
 * result (encrypted; NIN keeps only `found`), the name match score and the
 * cost. Kept 6 years after offboarding (SECURITY §6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_checks', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('driver', 40);
            $table->text('type');
            $table->char('input_hash', 64);
            $table->text('status');
            $table->string('error', 40)->nullable();
            $table->text('result')->nullable();
            $table->smallInteger('name_score')->nullable();
            $table->string('provider_ref', 100)->nullable();
            $table->bigInteger('cost_kobo')->default(0);
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['partner_id', 'type', 'id']);
            $table->index(['type', 'input_hash']);
        });

        DB::statement("ALTER TABLE partner_checks ADD CONSTRAINT partner_checks_type_check CHECK (type IN ('cac', 'tin', 'bank_account', 'nin'))");
        DB::statement("ALTER TABLE partner_checks ADD CONSTRAINT partner_checks_status_check CHECK (status IN ('found', 'not_found', 'unavailable'))");
        DB::statement('ALTER TABLE partner_checks ADD CONSTRAINT partner_checks_cost_check CHECK (cost_kobo >= 0)');
        DB::statement('ALTER TABLE partner_checks ADD CONSTRAINT partner_checks_score_check CHECK (name_score IS NULL OR name_score BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_checks');
    }
};
