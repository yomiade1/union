<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A partner's brands (PTR-04, ADR-037): one primary, more for multi-brand partners.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_brands', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('slug', 80);
            $table->foreignId('logo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('description')->default(new Expression("'{}'::jsonb"));
            $table->jsonb('category_term_ids')->default(new Expression("'[]'::jsonb"));
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();

            $table->unique(['partner_id', 'slug']);
        });

        DB::statement('CREATE UNIQUE INDEX partner_brands_primary_unique ON partner_brands (partner_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_brands');
    }
};
