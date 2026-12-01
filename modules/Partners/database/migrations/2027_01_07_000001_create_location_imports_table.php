<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A partner's bulk location import (S4.21, PTR-04, PARTNERS §14): the uploaded
 * CSV or XLSX file (private media kept 24 hours), whether its first row holds
 * column names, the column mapping, and the counts saved. Uploaded, then
 * mapped, then saved or discarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_imports', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('format');
            $table->boolean('has_header')->default(true);
            $table->jsonb('mapping')->nullable();
            $table->text('status')->default('uploaded');
            $table->integer('row_count')->default(0);
            $table->integer('created_count')->default(0);
            $table->integer('updated_count')->default(0);
            $table->integer('skipped_count')->default(0);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('saved_at')->nullable();
            $table->timestampsTz();

            $table->index(['partner_id', 'id']);
        });

        DB::statement("ALTER TABLE location_imports ADD CONSTRAINT location_imports_format_check CHECK (format IN ('csv', 'xlsx'))");
        DB::statement("ALTER TABLE location_imports ADD CONSTRAINT location_imports_status_check CHECK (status IN ('uploaded', 'mapped', 'saved', 'discarded'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('location_imports');
    }
};
