<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Member lists uploaded by a union, council or branch (UNI-03, ADR-031). The file
 * is private media; problems are stored as row numbers and problem names only,
 * never cell values. At most one active list per organisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_lists', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('file_name', 150);
            $table->text('format');
            $table->boolean('has_header')->default(true);
            $table->jsonb('mapping')->nullable();
            $table->integer('row_count')->default(0);
            $table->integer('valid_count')->default(0);
            $table->integer('error_count')->default(0);
            $table->jsonb('errors')->default(new Expression("'[]'::jsonb"));
            $table->integer('matched')->nullable();
            $table->integer('unmatched')->nullable();
            $table->text('status')->default('uploaded');
            $table->timestampTz('effective_at')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->text('failure')->nullable();
            $table->timestampsTz();

            $table->index(['organisation_id', 'status']);
        });

        DB::statement("ALTER TABLE member_lists ADD CONSTRAINT member_lists_format_check CHECK (format IN ('csv', 'xlsx'))");
        DB::statement("ALTER TABLE member_lists ADD CONSTRAINT member_lists_status_check CHECK (status IN ('uploaded', 'processing', 'ready', 'failed', 'active', 'replaced', 'discarded'))");
        DB::statement("CREATE UNIQUE INDEX member_lists_one_active_unique ON member_lists (organisation_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        Schema::dropIfExists('member_lists');
    }
};
