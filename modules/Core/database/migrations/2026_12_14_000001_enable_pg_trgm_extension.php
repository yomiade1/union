<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Trigram matching for the union search (S3.01, Modules\Orgs\Support\UnionSearch).
 * pg_trgm is a trusted extension (PostgreSQL 13+), so the database owner can
 * create it without being a superuser.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
    }

    public function down(): void
    {
        // Without CASCADE: refused while an index or column still uses it.
        DB::statement('DROP EXTENSION IF EXISTS pg_trgm');
    }
};
