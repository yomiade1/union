<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Unions that ask to join from the public form (ORG-02). The contact's details
 * live only here and in the invited union account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_applications', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->jsonb('details');
            $table->string('contact_name', 120);
            $table->string('contact_title', 80)->nullable();
            $table->string('contact_email', 254);
            $table->string('contact_phone_e164', 16)->nullable();
            $table->text('status')->default('submitted');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('organisation_id')->nullable()->constrained('organisations')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE organisation_applications ADD CONSTRAINT organisation_applications_status_check CHECK (status IN ('submitted', 'approved', 'rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_applications');
    }
};
