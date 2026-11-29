<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Append-only, hash-chained audit log (docs/SECURITY.md §8). A trigger refuses
 * every UPDATE, and every DELETE or TRUNCATE unless the transaction has set
 * app.audit_purge to 'on' (the retention purge).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id()->generatedAs();
            $table->char('ulid', 26)->unique();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_label');
            $table->text('action');
            $table->text('subject_type')->nullable();
            $table->text('subject_id')->nullable();
            $table->jsonb('before');
            $table->jsonb('after');
            $table->jsonb('meta');
            $table->unsignedBigInteger('organisation_id')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->text('ua')->nullable();
            $table->timestampTz('created_at', 6);
            $table->char('prev_hash', 64);
            $table->char('hash', 64);

            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' OR coalesce(current_setting('app.audit_purge', true), '') <> 'on' THEN
                    RAISE EXCEPTION 'audit_logs is append-only';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_append_only
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only();

            CREATE TRIGGER audit_logs_no_truncate
                BEFORE TRUNCATE ON audit_logs
                FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_append_only();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_append_only()');
    }
};
