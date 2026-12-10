<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Requirement type `team`, the "Invite your staff" task (S5.08). The M4
 * check is dropped and added again, never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE requirements DROP CONSTRAINT requirements_type_check');
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_type_check CHECK (type IN ('field', 'question', 'training', 'document', 'check', 'bank_account', 'brand', 'locations', 'agreement', 'team'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM requirements WHERE type = 'team'");
        DB::statement('ALTER TABLE requirements DROP CONSTRAINT requirements_type_check');
        DB::statement("ALTER TABLE requirements ADD CONSTRAINT requirements_type_check CHECK (type IN ('field', 'question', 'training', 'document', 'check', 'bank_account', 'brand', 'locations', 'agreement'))");
    }
};
