<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M4 close review: the free Dojah address setting is replaced by an environment
 * choice (live or sandbox) mapped to Dojah's own hosts in DojahDriver. A saved
 * address on the sandbox host becomes `sandbox`; anything else keeps the default
 * (`live`). The old row stays (settings:sync marks it orphaned). Data only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('settings')->where('key', 'partners.checks.dojah.base_url')->get(['scope_type', 'scope_id', 'value']);
        foreach ($rows as $row) {
            $address = json_decode((string) $row->value, true);
            if (! is_string($address) || parse_url($address, PHP_URL_HOST) !== 'sandbox.dojah.io') {
                continue;
            }
            $exists = DB::table('settings')->where('key', 'partners.checks.dojah.environment')
                ->where('scope_type', $row->scope_type)->where('scope_id', $row->scope_id)->exists();
            if (! $exists) {
                DB::table('settings')->insert([
                    'key' => 'partners.checks.dojah.environment', 'scope_type' => $row->scope_type, 'scope_id' => $row->scope_id,
                    'value' => json_encode('sandbox'), 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Data only: nothing to undo.
    }
};
