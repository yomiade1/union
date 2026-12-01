<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The default requirement sets (S4.08, ADR-039, PARTNERS §10): Standard,
 * Regulated businesses and Group buy suppliers. Each is inserted once, by name,
 * with version 1 and its first revision. Labels stay empty, so the lang lines
 * apply when they are shown. Reads no settings and no lang. Never edit after it
 * has run in production: later changes to the defaults are new migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        $uploads = ['pdf', 'jpeg', 'png'];

        $sets = [
            [
                'name' => 'Standard',
                'applies_to' => ['types' => [], 'tiers' => [], 'categories' => [], 'states' => []],
                'priority' => 100,
                'requirements' => [
                    ['key' => 'business_details', 'group' => 'business', 'type' => 'field', 'minutes' => 3, 'rules' => ['fields' => [
                        ['field' => 'legal_name', 'required' => true],
                        ['field' => 'trading_name', 'required' => true],
                        ['field' => 'website', 'required' => false],
                    ]]],
                    ['key' => 'owner', 'group' => 'business', 'type' => 'field', 'minutes' => 1, 'rules' => ['fields' => [
                        ['field' => 'owner_name', 'required' => true],
                        ['field' => 'owner_role', 'required' => true],
                    ]]],
                    ['key' => 'tax_number', 'group' => 'business', 'type' => 'check', 'minutes' => 1, 'auto_pass' => true,
                        'rules' => ['check' => 'tin', 'fallback_formats' => $uploads, 'fallback_max_mb' => 5]],
                    ['key' => 'cac', 'group' => 'proof', 'type' => 'check', 'minutes' => 2,
                        'rules' => ['check' => 'cac', 'fallback_formats' => $uploads, 'fallback_max_mb' => 5]],
                    ['key' => 'brand', 'group' => 'brand', 'type' => 'brand', 'minutes' => 3, 'rules' => ['needs_logo' => true]],
                    ['key' => 'locations', 'group' => 'brand', 'type' => 'locations', 'minutes' => 5, 'rules' => ['min' => 1]],
                    ['key' => 'agreement', 'group' => 'agreement', 'type' => 'agreement', 'minutes' => 8, 'rules' => ['agreement_type' => 'partner']],
                ],
            ],
            [
                'name' => 'Regulated businesses',
                'applies_to' => ['types' => ['regulated'], 'tiers' => [], 'categories' => [], 'states' => []],
                'priority' => 110,
                'requirements' => [
                    ['key' => 'licence', 'group' => 'proof', 'type' => 'document', 'minutes' => 3, 'expires' => true, 'sort' => 10,
                        'rules' => ['formats' => $uploads, 'max_mb' => 10]],
                ],
            ],
            [
                'name' => 'Group buy suppliers',
                'applies_to' => ['types' => ['group_buy_supplier'], 'tiers' => [], 'categories' => [], 'states' => []],
                'priority' => 110,
                'requirements' => [
                    ['key' => 'bank_account', 'group' => 'paid', 'type' => 'bank_account', 'minutes' => 3, 'rules' => new stdClass],
                    ['key' => 'supply_capacity', 'group' => 'business', 'type' => 'question', 'minutes' => 2, 'blocking' => true, 'sort' => 10,
                        'rules' => ['kind' => 'text', 'max' => 500]],
                ],
            ],
        ];

        $now = now();
        foreach ($sets as $set) {
            if (DB::table('requirement_sets')->where('name', $set['name'])->exists()) {
                continue;
            }

            $setRow = [
                'ulid' => strtolower((string) Str::ulid()),
                'name' => $set['name'],
                'description' => null,
                'applies_to' => $set['applies_to'],
                'priority' => $set['priority'],
                'version' => 1,
                'active' => true,
            ];
            $setId = DB::table('requirement_sets')->insertGetId([
                ...$setRow,
                'applies_to' => json_encode($set['applies_to']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $snapshot = [];
            foreach ($set['requirements'] as $sort => $requirement) {
                $row = [
                    'ulid' => strtolower((string) Str::ulid()),
                    'key' => $requirement['key'],
                    'group' => $requirement['group'],
                    'type' => $requirement['type'],
                    'label' => new stdClass,
                    'why' => new stdClass,
                    'minutes' => $requirement['minutes'],
                    'blocking' => $requirement['blocking'] ?? true,
                    'waivable' => false,
                    'auto_pass' => $requirement['auto_pass'] ?? false,
                    'expires' => $requirement['expires'] ?? false,
                    'help_key' => null,
                    'rules' => $requirement['rules'],
                    'sort' => $requirement['sort'] ?? $sort,
                ];
                DB::table('requirements')->insert([
                    ...$row,
                    'requirement_set_id' => $setId,
                    'label' => '{}',
                    'why' => '{}',
                    'rules' => json_encode($row['rules']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $snapshot[] = $row;
            }

            DB::table('requirement_set_revisions')->insert([
                'requirement_set_id' => $setId,
                'version' => 1,
                'snapshot' => json_encode(['set' => $setRow, 'requirements' => $snapshot]),
                'changed_by' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('requirement_sets')->whereIn('name', ['Standard', 'Regulated businesses', 'Group buy suppliers'])->delete();
    }
};
