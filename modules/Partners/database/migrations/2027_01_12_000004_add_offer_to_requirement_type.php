<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Requirement type `offer`, the "Your first deal" task (S5.12). The check is
 * dropped and added again, never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE requirements DROP CONSTRAINT requirements_type_check');
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_type_check CHECK (type IN ('field', 'question', 'training', 'document', 'check', 'bank_account', 'brand', 'locations', 'agreement', 'team', 'offer'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM requirements WHERE type = 'offer'");
        DB::statement('ALTER TABLE requirements DROP CONSTRAINT requirements_type_check');
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_type_check CHECK (type IN ('field', 'question', 'training', 'document', 'check', 'bank_account', 'brand', 'locations', 'agreement', 'team'))");
    }
};
