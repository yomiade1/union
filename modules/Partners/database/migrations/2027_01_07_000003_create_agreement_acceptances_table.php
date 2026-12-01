<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Who signed which agreement version (S4.22, PTR-06, ADR-042): the acceptor
 * (a partner now; morph, no foreign key), the person, the typed name, the
 * locale, the sha256 of the summary shown, the address and browser, and the
 * PDF copy (S4.23). Append only: a trigger refuses deletes and every update
 * except setting pdf_media_id once, from empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('agreement_id')->constrained('agreements')->restrictOnDelete();
            $table->string('acceptor_type', 100);
            $table->unsignedBigInteger('acceptor_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('signed_name', 150);
            $table->string('locale', 5);
            $table->char('summary_hash', 64);
            $table->ipAddress('ip')->nullable();
            $table->string('ua', 255)->nullable();
            $table->foreignId('pdf_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['agreement_id', 'acceptor_type', 'acceptor_id']);
            $table->index(['acceptor_type', 'acceptor_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION agreement_acceptances_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE'
                    AND OLD.pdf_media_id IS NULL
                    AND NEW.pdf_media_id IS NOT NULL
                    AND (to_jsonb(NEW) - 'pdf_media_id') = (to_jsonb(OLD) - 'pdf_media_id')
                THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'agreement_acceptances is append-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER agreement_acceptances_append_only
                BEFORE UPDATE OR DELETE ON agreement_acceptances
                FOR EACH ROW EXECUTE FUNCTION agreement_acceptances_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_acceptances');
        DB::unprepared('DROP FUNCTION IF EXISTS agreement_acceptances_append_only()');
    }
};
