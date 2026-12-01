<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Agreement versions (S4.22, PTR-06, ADR-042): a plain summary, the full
 * terms and "what changed", each per locale, with the date the version
 * starts. Once published a version is frozen for good: a trigger refuses a
 * delete and any change to its words, dates or type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->text('type');
            $table->string('version', 20);
            $table->jsonb('summary');
            $table->jsonb('body');
            $table->jsonb('changes')->default(new Expression("'{}'::jsonb"));
            $table->timestampTz('effective_at');
            $table->boolean('requires_resign')->default(true);
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['type', 'version']);
            $table->index(['type', 'published_at', 'effective_at']);
        });

        DB::statement("ALTER TABLE agreements ADD CONSTRAINT agreements_type_check CHECK (type IN ('partner', 'union', 'member_terms', 'privacy'))");
        DB::statement("ALTER TABLE agreements ADD CONSTRAINT agreements_version_check CHECK (version ~ '^[A-Za-z0-9.-]+$')");
        DB::statement("ALTER TABLE agreements ADD CONSTRAINT agreements_english_check CHECK (jsonb_exists(summary, 'en') AND jsonb_exists(body, 'en'))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION agreements_published_frozen() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.published_at IS NOT NULL THEN
                        RAISE EXCEPTION 'agreements: a published version cannot be deleted';
                    END IF;
                    RETURN OLD;
                END IF;
                IF OLD.published_at IS NOT NULL AND (
                    NEW.type IS DISTINCT FROM OLD.type
                    OR NEW.version IS DISTINCT FROM OLD.version
                    OR NEW.summary IS DISTINCT FROM OLD.summary
                    OR NEW.body IS DISTINCT FROM OLD.body
                    OR NEW.changes IS DISTINCT FROM OLD.changes
                    OR NEW.effective_at IS DISTINCT FROM OLD.effective_at
                    OR NEW.requires_resign IS DISTINCT FROM OLD.requires_resign
                    OR NEW.published_at IS DISTINCT FROM OLD.published_at
                ) THEN
                    RAISE EXCEPTION 'agreements: a published version cannot be changed';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER agreements_published_frozen
                BEFORE UPDATE OR DELETE ON agreements
                FOR EACH ROW EXECUTE FUNCTION agreements_published_frozen();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
        DB::unprepared('DROP FUNCTION IF EXISTS agreements_published_frozen()');
    }
};
