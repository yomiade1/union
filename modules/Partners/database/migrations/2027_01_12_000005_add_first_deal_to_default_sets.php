<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The blocking "Your first deal" task (S5.12, key first_deal, group deal, type
 * offer, rules {min: 1}, 10 minutes) on the Standard and Group buy suppliers
 * sets, each moving up one version with a revision holding its requirements
 * and review items. A set already holding the key keeps it. Reads no settings
 * and no lang. Never edit after it has run in production.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['Standard', 'Group buy suppliers'] as $name) {
            $this->add($name);
        }
    }

    private function add(string $name): void
    {
        $set = DB::table('requirement_sets')->where('name', $name)->first();
        if ($set === null || DB::table('requirements')->where('requirement_set_id', $set->id)->where('key', 'first_deal')->whereNull('retired_at')->exists()) {
            return;
        }

        $now = now();
        $sort = (int) DB::table('requirements')->where('requirement_set_id', $set->id)->max('sort') + 1;
        DB::table('requirements')->insert([
            'ulid' => strtolower((string) Str::ulid()),
            'requirement_set_id' => $set->id,
            'key' => 'first_deal',
            'group' => 'deal',
            'type' => 'offer',
            'label' => '{}',
            'why' => '{}',
            'minutes' => 10,
            'blocking' => true,
            'waivable' => false,
            'auto_pass' => false,
            'expires' => false,
            'help_key' => null,
            'rules' => '{"min":1}',
            'sort' => $sort,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $version = (int) $set->version + 1;
        DB::table('requirement_sets')->where('id', $set->id)->update(['version' => $version, 'updated_at' => $now]);

        $json = fn (mixed $value): mixed => is_string($value) ? json_decode($value, true) : $value;
        $requirements = DB::table('requirements')->where('requirement_set_id', $set->id)->whereNull('retired_at')
            ->orderBy('sort')->orderBy('id')->get()
            ->map(fn (object $r): array => [
                'ulid' => $r->ulid, 'key' => $r->key, 'group' => $r->group, 'type' => $r->type,
                'label' => $json($r->label), 'why' => $json($r->why), 'minutes' => (int) $r->minutes,
                'blocking' => (bool) $r->blocking, 'waivable' => (bool) $r->waivable, 'auto_pass' => (bool) $r->auto_pass,
                'expires' => (bool) $r->expires, 'help_key' => $r->help_key, 'rules' => $json($r->rules), 'sort' => (int) $r->sort,
            ])->values()->all();
        $reviewItems = DB::table('review_items')->where('requirement_set_id', $set->id)->whereNull('retired_at')
            ->orderBy('sort')->orderBy('id')->get()
            ->map(fn (object $i): array => [
                'ulid' => $i->ulid, 'key' => $i->key, 'label' => $json($i->label), 'help' => $json($i->help), 'sort' => (int) $i->sort,
            ])->values()->all();

        DB::table('requirement_set_revisions')->insert([
            'requirement_set_id' => $set->id,
            'version' => $version,
            'snapshot' => json_encode([
                'set' => [
                    'ulid' => $set->ulid,
                    'name' => $set->name,
                    'description' => $set->description,
                    'applies_to' => $json($set->applies_to),
                    'priority' => (int) $set->priority,
                    'version' => $version,
                    'active' => (bool) $set->active,
                ],
                'requirements' => $requirements,
                'review_items' => $reviewItems,
            ]),
            'changed_by' => null,
            'created_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('requirements')->where('key', 'first_deal')->where('type', 'offer')->delete();
    }
};
