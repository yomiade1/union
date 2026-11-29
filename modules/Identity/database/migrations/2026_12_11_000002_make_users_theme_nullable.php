<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * users.theme: null means the person has not chosen (theme.default_mode applies).
 * Rows still on the old default `auto` had not chosen either. The check stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ALTER COLUMN theme DROP DEFAULT');
        DB::statement('ALTER TABLE users ALTER COLUMN theme DROP NOT NULL');
        DB::table('users')->where('theme', 'auto')->update(['theme' => null]);
    }

    public function down(): void
    {
        DB::table('users')->whereNull('theme')->update(['theme' => 'auto']);
        DB::statement('ALTER TABLE users ALTER COLUMN theme SET NOT NULL');
        DB::statement("ALTER TABLE users ALTER COLUMN theme SET DEFAULT 'auto'");
    }
};
