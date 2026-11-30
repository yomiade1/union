<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Data requests (MEM-08, SECURITY §5, ADR-036): every export, deletion and
 * correction a person asks for, with its due date. Platform data (no OrgScope).
 * `details` holds the member's correction text, encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('type');
            $table->text('status')->default('received');
            $table->text('details')->nullable();
            $table->timestampTz('due_at');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->foreignId('file_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['status', 'due_at']);
            $table->index(['user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE data_requests ADD CONSTRAINT data_requests_type_check CHECK (type IN ('export', 'delete', 'correct'))");
        DB::statement("ALTER TABLE data_requests ADD CONSTRAINT data_requests_status_check CHECK (status IN ('received', 'in_progress', 'completed', 'refused'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
    }
};
