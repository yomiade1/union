<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Wording saved in the admin panel (Content → Translations). A row wins over the
 * lang file line with the same locale and full key (`group.item`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 8);
            $table->string('key');
            $table->text('value');
            $table->string('status', 16)->default('draft');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['locale', 'key']);
        });

        DB::statement("ALTER TABLE translations ADD CONSTRAINT translations_status_check CHECK (status IN ('draft', 'reviewed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
