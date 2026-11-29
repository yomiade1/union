<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The organisation tree (ORG-01, ADR-027): federations, unions, councils and
 * branches. `path` lists the ancestor ids and its own; there is no platform row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('organisations')->restrictOnDelete();
            $table->text('path');
            $table->smallInteger('depth');
            $table->text('type');
            $table->string('name', 150);
            $table->string('short_name', 30)->nullable();
            $table->string('slug', 80)->unique();
            $table->char('state', 2)->nullable();
            $table->string('lga', 80)->nullable();
            $table->text('status')->default('onboarding');
            $table->integer('revenue_share_bps')->nullable();
            $table->text('agreement_version')->nullable();
            $table->timestampTz('agreement_accepted_at')->nullable();
            $table->foreignId('agreement_accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('agreement_signed_name')->nullable();
            $table->jsonb('meta')->default(new Expression("'{}'::jsonb"));
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['parent_id', 'name'])->nullsNotDistinct();
        });

        // The 36 states and the FCT (ISO 3166-2:NG), as in Modules\Orgs\Support\NigerianStates::CODES when this ran.
        $states = "'AB', 'AD', 'AK', 'AN', 'BA', 'BY', 'BE', 'BO', 'CR', 'DE', 'EB', 'ED', 'EK', 'EN', 'FC', 'GO', 'IM', 'JI', 'KD', 'KN', 'KT', 'KE', 'KO', 'KW', 'LA', 'NA', 'NI', 'OG', 'ON', 'OS', 'OY', 'PL', 'RI', 'SO', 'TA', 'YO', 'ZA'";
        DB::statement("ALTER TABLE organisations ADD CONSTRAINT organisations_type_check CHECK (type IN ('federation', 'union', 'council', 'branch'))");
        DB::statement("ALTER TABLE organisations ADD CONSTRAINT organisations_status_check CHECK (status IN ('onboarding', 'active', 'suspended'))");
        DB::statement("ALTER TABLE organisations ADD CONSTRAINT organisations_state_check CHECK (state IN ({$states}))");
        DB::statement('CREATE INDEX organisations_path_index ON organisations (path text_pattern_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('organisations');
    }
};
