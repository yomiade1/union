<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * partner_requirements.check_id (S4.10) now points at the check behind a
 * check task (S4.14); a removed check leaves the task without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_requirements', function (Blueprint $table): void {
            $table->foreign('check_id')->references('id')->on('partner_checks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partner_requirements', function (Blueprint $table): void {
            $table->dropForeign(['check_id']);
        });
    }
};
