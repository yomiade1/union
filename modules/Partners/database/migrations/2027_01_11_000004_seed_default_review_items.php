<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The default review checklist items (S5.02, ADR-046) on the default
 * requirement sets, by set name. Each set that gains items moves up one version
 * with a revision holding its requirements and items. A set already holding a
 * key keeps it. Reads no settings and no lang. Never edit after it has run in
 * production.
 */
return new class extends Migration
{
    private const array ITEMS = [
        'Standard' => [
            ['key' => 'identity_confirmed', 'label' => 'Business is real and matches its CAC record'],
            ['key' => 'contact_reached', 'label' => 'Contact phone and email confirmed'],
            ['key' => 'deal_fair', 'label' => 'First deal is clear and fair'],
            ['key' => 'no_flags_open', 'label' => 'Risk flags checked'],
        ],
        'Regulated businesses' => [
            ['key' => 'licence_valid', 'label' => 'Licence is valid and in date'],
        ],
        'Group buy suppliers' => [
            ['key' => 'supply_capacity', 'label' => 'Can supply the quantities promised'],
        ],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::ITEMS as $name => $items) {
            $set = DB::table('requirement_sets')->where('name', $name)->first();
            if ($set === null) {
                continue;
            }

            $added = 0;
            foreach ($items as $sort => $item) {
                $taken = DB::table('review_items')->where('requirement_set_id', $set->id)->where('key', $item['key'])->whereNull('retired_at')->exists();
                if ($taken) {
                    continue;
                }
                DB::table('review_items')->insert([
                    'ulid' => strtolower((string) Str::ulid()),
                    'requirement_set_id' => $set->id,
                    'key' => $item['key'],
                    'label' => json_encode(['en' => $item['label']]),
                    'help' => '{}',
                    'sort' => $sort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $added++;
            }
            if ($added === 0) {
                continue;
            }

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
    }

    public function down(): void
    {
        $keys = array_merge(...array_map(fn (array $items): array => array_column($items, 'key'), array_values(self::ITEMS)));
        DB::table('review_items')->whereIn('key', $keys)->delete();
    }
};
