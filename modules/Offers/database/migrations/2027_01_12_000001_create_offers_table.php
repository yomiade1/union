<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Deals partners offer members (S5.10, OFR-01 to OFR-03, ADR-044). Money is
 * integer kobo, percentages basis points. Text columns are locale => text with
 * English required in the title. code_salt and static_code are encrypted by
 * the model; rotating codes are derived, never stored (ADR-045).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('partner_brands')->nullOnDelete();
            $table->text('audience')->default('members');
            $table->text('type');
            $table->foreignId('category_term_id')->constrained('terms')->restrictOnDelete();
            $table->jsonb('title');
            $table->jsonb('summary')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('terms')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('exclusions')->default(new Expression("'{}'::jsonb"));
            $table->text('discount_type');
            $table->integer('discount_bps')->nullable();
            $table->bigInteger('discount_kobo')->nullable();
            $table->bigInteger('max_discount_kobo')->nullable();
            $table->bigInteger('min_spend_kobo')->nullable();
            $table->bigInteger('normal_price_kobo')->nullable();
            $table->text('status')->default('draft');
            $table->string('review_note', 500)->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->jsonb('schedule')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('limits')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('targeting')->default(new Expression("'{\"unions\":[],\"branches\":[],\"states\":[]}'::jsonb"));
            $table->boolean('all_locations')->default(true);
            $table->bigInteger('estimate_spend_kobo')->nullable();
            $table->text('code_salt');
            $table->text('static_code')->nullable();
            $table->string('link_url', 500)->nullable();
            $table->timestampTz('featured_until')->nullable();
            $table->integer('version')->default(1);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('went_live_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('meta')->default(new Expression("'{}'::jsonb"));
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['partner_id', 'status']);
            $table->index(['status', 'starts_at']);
            $table->index(['status', 'ends_at']);
            $table->index(['category_term_id', 'status']);
        });

        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_audience_check CHECK (audience IN ('members', 'organisations'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_type_check CHECK (type IN ('instore_static', 'instore_rotating', 'qr_scan', 'online_code', 'online_link', 'member_price', 'referral'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_discount_type_check CHECK (discount_type IN ('percent', 'amount', 'fixed_price', 'freebie'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_status_check CHECK (status IN ('draft', 'in_review', 'changes_requested', 'scheduled', 'live', 'paused', 'ended', 'rejected'))");
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_title_check CHECK (COALESCE(jsonb_typeof(title->'en') = 'string' AND length(title->>'en') > 0, false))");
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_discount_bps_check CHECK (discount_bps IS NULL OR discount_bps BETWEEN 1 AND 10000)');
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_discount_kobo_check CHECK (discount_kobo IS NULL OR discount_kobo > 0)');
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_money_check CHECK ((max_discount_kobo IS NULL OR max_discount_kobo > 0) AND (min_spend_kobo IS NULL OR min_spend_kobo >= 0) AND (normal_price_kobo IS NULL OR normal_price_kobo > 0) AND (estimate_spend_kobo IS NULL OR estimate_spend_kobo > 0))');
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_discount_shape_check CHECK (
            (discount_type <> 'percent' OR discount_bps IS NOT NULL)
            AND (discount_type <> 'amount' OR discount_kobo IS NOT NULL)
            AND (discount_type <> 'fixed_price' OR (discount_kobo IS NOT NULL AND normal_price_kobo IS NOT NULL AND normal_price_kobo > discount_kobo))
        )");
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_dates_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
        DB::statement('CREATE INDEX offers_targeting_gin ON offers USING gin (targeting)');
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
