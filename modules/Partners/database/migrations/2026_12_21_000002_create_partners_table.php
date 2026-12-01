<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Partners (PTR-01, ADR-037): the business, its CAC and tax details, contact,
 * risk flags and the columns M5 to M7 need (health, account manager,
 * commission). Partner-owned rows elsewhere carry partner_id and PartnerScope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('trading_name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->foreignId('type_term_id')->constrained('terms')->restrictOnDelete();
            $table->foreignId('category_term_id')->constrained('terms')->restrictOnDelete();
            $table->char('state', 2);
            $table->integer('locations_estimate')->default(1);
            $table->text('status')->default('draft');
            $table->text('tier')->default('standard');
            $table->string('cac_no', 20)->nullable();
            $table->text('cac_type')->nullable();
            $table->date('cac_registered_on')->nullable();
            $table->string('registered_address', 300)->nullable();
            $table->text('tin')->nullable();
            $table->char('tin_hash', 64)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('owner_name', 150)->nullable();
            $table->text('owner_role')->nullable();
            $table->string('contact_name', 120);
            $table->string('contact_email', 254);
            $table->string('contact_phone_e164', 16);
            $table->char('contact_phone_hash', 64);
            $table->timestampTz('contact_phone_confirmed_at')->nullable();
            $table->jsonb('flags')->default(new Expression("'[]'::jsonb"));
            $table->smallInteger('health_score')->nullable();
            $table->text('health_band')->nullable();
            $table->foreignId('account_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('commission_model')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('review_due_at')->nullable();
            $table->timestampTz('went_live_at')->nullable();
            $table->boolean('assisted')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handed_over_at')->nullable();
            $table->jsonb('meta')->default(new Expression("'{}'::jsonb"));
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['status', 'review_due_at']);
            $table->index('contact_phone_hash');
            $table->index('cac_no');
            $table->index('tin_hash');
        });

        // The 36 states and the FCT (ISO 3166-2:NG), as in Modules\Orgs\Support\NigerianStates::CODES when this ran.
        $states = "'AB', 'AD', 'AK', 'AN', 'BA', 'BY', 'BE', 'BO', 'CR', 'DE', 'EB', 'ED', 'EK', 'EN', 'FC', 'GO', 'IM', 'JI', 'KD', 'KN', 'KT', 'KE', 'KO', 'KW', 'LA', 'NA', 'NI', 'OG', 'ON', 'OS', 'OY', 'PL', 'RI', 'SO', 'TA', 'YO', 'ZA'";
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_state_check CHECK (state IN ({$states}))");
        DB::statement('ALTER TABLE partners ADD CONSTRAINT partners_locations_estimate_check CHECK (locations_estimate BETWEEN 1 AND 100000)');
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check CHECK (status IN ('draft', 'submitted', 'in_review', 'changes_requested', 'approved', 'live', 'paused', 'suspended', 'offboarded'))");
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_tier_check CHECK (tier IN ('standard', 'trusted', 'strategic'))");
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_cac_type_check CHECK (cac_type IN ('rc', 'bn', 'it'))");
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_owner_role_check CHECK (owner_role IN ('owner', 'director', 'partner', 'manager'))");
        // Typo-tolerant duplicate checks on the business name (S4.07); pg_trgm exists since S3.01.
        DB::statement('CREATE INDEX partners_trading_name_trgm ON partners USING gin (lower(trading_name) gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
