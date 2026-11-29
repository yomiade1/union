<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The permission tables' team column (S1.10) now points at organisations:
 * an organisation that holds roles cannot be deleted.
 */
return new class extends Migration
{
    private const array TABLES = ['roles', 'model_has_roles', 'model_has_permissions'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->foreign('organisation_id', $name.'_organisation_id_foreign')
                    ->references('id')->on('organisations')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropForeign($name.'_organisation_id_foreign');
            });
        }
    }
};
