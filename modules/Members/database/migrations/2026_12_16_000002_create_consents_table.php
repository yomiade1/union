<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What each person agreed to, with the wording version they saw (SECURITY §5).
 * Append only: a trigger refuses updates, so a withdrawal is a new row with
 * granted = false. Rows go with the person (cascade on delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('purpose');
            $table->string('version', 20);
            $table->boolean('granted');
            $table->text('source');
            $table->ipAddress('ip')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'purpose', 'id']);
        });

        DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_purpose_check CHECK (purpose IN ('deals', 'union_news', 'programmes', 'payslip'))");
        DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_source_check CHECK (source IN ('joining', 'settings', 'payslip'))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION consents_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'consents is append-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER consents_append_only
                BEFORE UPDATE ON consents
                FOR EACH ROW EXECUTE FUNCTION consents_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        DB::unprepared('DROP FUNCTION IF EXISTS consents_append_only()');
    }
};
