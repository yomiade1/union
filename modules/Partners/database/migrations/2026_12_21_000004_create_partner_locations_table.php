<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A partner's locations (PTR-04, ADR-037): address, typed coordinates inside
 * Nigeria, weekly and holiday hours, and a normalised address_key for
 * duplicate checks (set by PartnerLocation on save).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_locations', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('partner_brands')->nullOnDelete();
            $table->string('name', 150);
            $table->string('address', 300);
            $table->char('state', 2);
            $table->string('lga', 80)->nullable();
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->string('phone_e164', 16)->nullable();
            $table->jsonb('hours')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('holiday_hours')->default(new Expression("'[]'::jsonb"));
            $table->text('status')->default('active');
            $table->string('external_ref', 80)->nullable();
            $table->char('address_key', 40);
            $table->timestampsTz();

            $table->index(['partner_id', 'address_key']);
            $table->index('state');
        });

        // The 36 states and the FCT (ISO 3166-2:NG), as in Modules\Orgs\Support\NigerianStates::CODES when this ran.
        $states = "'AB', 'AD', 'AK', 'AN', 'BA', 'BY', 'BE', 'BO', 'CR', 'DE', 'EB', 'ED', 'EK', 'EN', 'FC', 'GO', 'IM', 'JI', 'KD', 'KN', 'KT', 'KE', 'KO', 'KW', 'LA', 'NA', 'NI', 'OG', 'ON', 'OS', 'OY', 'PL', 'RI', 'SO', 'TA', 'YO', 'ZA'";
        DB::statement("ALTER TABLE partner_locations ADD CONSTRAINT partner_locations_state_check CHECK (state IN ({$states}))");
        DB::statement("ALTER TABLE partner_locations ADD CONSTRAINT partner_locations_status_check CHECK (status IN ('active', 'closed'))");
        // Both coordinates or neither, inside Nigeria's box (lat 4 to 14, lng 2.5 to 15).
        DB::statement('ALTER TABLE partner_locations ADD CONSTRAINT partner_locations_point_check CHECK (
            (lat IS NULL AND lng IS NULL)
            OR (lat IS NOT NULL AND lng IS NOT NULL AND lat BETWEEN 4 AND 14 AND lng BETWEEN 2.5 AND 15)
        )');
        DB::statement('CREATE UNIQUE INDEX partner_locations_external_ref_unique ON partner_locations (partner_id, external_ref) WHERE external_ref IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_locations');
    }
};
