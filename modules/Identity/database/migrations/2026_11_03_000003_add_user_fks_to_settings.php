<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * settings.updated_by and setting_revisions.changed_by point at users (left
 * without a key in S1.08). Deleting a user keeps the history and clears the link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('setting_revisions', function (Blueprint $table): void {
            $table->foreign('changed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('setting_revisions', function (Blueprint $table): void {
            $table->dropForeign(['changed_by']);
        });

        Schema::table('settings', function (Blueprint $table): void {
            $table->dropForeign(['updated_by']);
        });
    }
};
