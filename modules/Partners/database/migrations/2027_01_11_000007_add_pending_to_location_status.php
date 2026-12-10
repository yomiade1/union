<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Location status `pending`: a live partner's location in a new state waits
 * for a change request (S5.07, ADR-047). Members never see it. The M4 check is
 * dropped and added again, never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE partner_locations DROP CONSTRAINT partner_locations_status_check');
        DB::statement("ALTER TABLE partner_locations ADD CONSTRAINT partner_locations_status_check CHECK (status IN ('active', 'closed', 'pending'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE partner_locations SET status = 'closed' WHERE status = 'pending'");
        DB::statement('ALTER TABLE partner_locations DROP CONSTRAINT partner_locations_status_check');
        DB::statement("ALTER TABLE partner_locations ADD CONSTRAINT partner_locations_status_check CHECK (status IN ('active', 'closed'))");
    }
};
