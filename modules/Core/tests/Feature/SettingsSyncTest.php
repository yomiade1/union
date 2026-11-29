<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function rawSettingRow(string $key, mixed $orphanedAt = null): void
{
    DB::table('settings')->insert([
        'key' => $key,
        'scope_type' => 'platform',
        'value' => json_encode('x'),
        'version' => 1,
        'orphaned_at' => $orphanedAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('fails when two modules declare the same key', function () {
    $this->useSettingsModules('settings-duplicate');

    $this->artisan('settings:sync')
        ->expectsOutputToContain('[brand.name] is declared by both [Brand] and [Core]')
        ->assertFailed();
});

it('marks a stored key without a definition as orphaned', function () {
    rawSettingRow('core.retired_thing');

    $this->artisan('settings:sync')->assertSuccessful();

    expect(DB::table('settings')->where('key', 'core.retired_thing')->value('orphaned_at'))->not->toBeNull()
        ->and(DB::table('settings')->where('key', 'core.retired_thing')->exists())->toBeTrue();
});

it('clears the orphan mark when the definition returns', function () {
    rawSettingRow('brand.tagline', now()->subDay());

    $this->artisan('settings:sync')->assertSuccessful();

    expect(DB::table('settings')->where('key', 'brand.tagline')->value('orphaned_at'))->toBeNull();
});

it('runs from platform:sync', function () {
    rawSettingRow('core.retired_thing');

    $this->artisan('platform:sync')->assertSuccessful();

    expect(DB::table('settings')->where('key', 'core.retired_thing')->value('orphaned_at'))->not->toBeNull();
});
