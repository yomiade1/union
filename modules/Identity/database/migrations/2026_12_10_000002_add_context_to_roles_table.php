<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What a role is used for (ADR-028): platform staff, organisations (union and
 * branch admins) or partners. Organisation roles are templates given to a person
 * in one organisation through model_has_roles.organisation_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->text('context')->default('platform');
        });

        DB::statement("ALTER TABLE roles ADD CONSTRAINT roles_context_check CHECK (context IN ('platform', 'organisation', 'partner'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE roles DROP CONSTRAINT IF EXISTS roles_context_check');

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('context');
        });
    }
};
