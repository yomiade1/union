<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('registers modules and inserts help keys', function () {
    $this->artisan('platform:sync')->assertSuccessful();

    $helpKey = DB::table('help_keys')->where('key', 'core.admin.dashboard')->first();
    expect($helpKey)->not->toBeNull()
        ->and($helpKey->module)->toBe('Core')
        ->and($helpKey->last_seen_at)->not->toBeNull();

    $module = DB::table('modules')->where('name', 'Core')->first();
    expect($module)->not->toBeNull()
        ->and($module->enabled)->toBeTrue()
        ->and($module->installed_at)->not->toBeNull();
});

it('changes nothing but last_seen_at on a second run', function () {
    $this->travelTo(now()->subDay());
    $this->artisan('platform:sync')->assertSuccessful();
    $this->travelBack();

    $before = DB::table('help_keys')->orderBy('id')->get()->map(fn (object $row): array => (array) $row);
    $modulesBefore = DB::table('modules')->orderBy('id')->get();

    $this->artisan('platform:sync')->assertSuccessful();

    $after = DB::table('help_keys')->orderBy('id')->get()->map(fn (object $row): array => (array) $row);

    expect($after)->toHaveCount($before->count())
        ->and($after->map(fn (array $row): array => array_diff_key($row, ['last_seen_at' => true]))->all())
        ->toEqual($before->map(fn (array $row): array => array_diff_key($row, ['last_seen_at' => true]))->all())
        ->and($after->first()['last_seen_at'])->not->toBe($before->first()['last_seen_at'])
        ->and(DB::table('modules')->orderBy('id')->get())->toEqual($modulesBefore);
});
