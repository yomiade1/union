<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Partner status `rejected` and the date a rejected partner may start again
 * (S5.01, ADR-046). The M4 check is dropped and added again, never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_status_check');
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check CHECK (status IN ('draft', 'submitted', 'in_review', 'changes_requested', 'approved', 'live', 'paused', 'suspended', 'offboarded', 'rejected'))");

        Schema::table('partners', function (Blueprint $table): void {
            $table->date('reapply_after')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropColumn('reapply_after');
        });
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_status_check');
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check CHECK (status IN ('draft', 'submitted', 'in_review', 'changes_requested', 'approved', 'live', 'paused', 'suspended', 'offboarded'))");
    }
};
