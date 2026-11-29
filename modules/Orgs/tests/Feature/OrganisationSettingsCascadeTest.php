<?php

declare(strict_types=1);

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingLocked;
use App\Support\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Modules\Core\Actions\UpdateSetting;

beforeEach(function () {
    $this->useSettingsModules('org-settings');
    $this->tree = $this->organisationTree();
});

function putSetting(mixed $value, ?object $scope = null, bool $lock = false, string $key = 'demo.limit'): void
{
    app(UpdateSetting::class)->handle('system', $key, $value, $scope, $lock);
}

it('reads the platform value at a branch', function () {
    expect(setting('demo.limit', $this->tree['branch']))->toBe(5);

    putSetting(9);

    expect(setting('demo.limit', $this->tree['branch']))->toBe(9);
});

it('lets a council value beat the platform for its branches', function () {
    putSetting(9);
    putSetting(12, $this->tree['council']);

    expect(setting('demo.limit', $this->tree['branch']))->toBe(12)
        ->and(setting('demo.limit', $this->tree['union']))->toBe(9)
        ->and(setting('demo.limit', $this->tree['other_branch']))->toBe(9);
});

it('lets a branch value beat the council', function () {
    putSetting(12, $this->tree['council']);
    putSetting(20, $this->tree['branch']);

    expect(setting('demo.limit', $this->tree['branch']))->toBe(20)
        ->and(setting('demo.limit', $this->tree['council']))->toBe(12);
});

it('lets a locked union value win over a branch value and blocks saving at the branch', function () {
    putSetting(20, $this->tree['branch']);
    putSetting(7, $this->tree['union'], lock: true);

    expect(setting('demo.limit', $this->tree['branch']))->toBe(7)
        ->and(fn () => putSetting(25, $this->tree['branch']))->toThrow(SettingLocked::class)
        ->and(fn () => putSetting(25, $this->tree['council']))->toThrow(SettingLocked::class);
});

it('skips the federation level', function () {
    putSetting(9);
    DB::table('settings')->insert([
        'key' => 'demo.limit', 'scope_type' => 'federation', 'scope_id' => $this->tree['federation']->id,
        'value' => '30', 'locked' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(SettingsRepository::class)->forget('demo.limit');

    expect(setting('demo.limit', $this->tree['branch']))->toBe(9)
        ->and(fn () => putSetting(9, $this->tree['federation']))->toThrow(InvalidArgumentException::class);
});

it('refuses a council-only setting at union level', function () {
    putSetting(4, $this->tree['council'], key: 'demo.council_only');

    expect(setting('demo.council_only', $this->tree['branch']))->toBe(4)
        ->and(fn () => putSetting(4, $this->tree['union'], key: 'demo.council_only'))->toThrow(InvalidArgumentException::class);
});

it('shows a new union value on the next branch read', function () {
    putSetting(8, $this->tree['union']);
    expect(setting('demo.limit', $this->tree['branch']))->toBe(8);

    putSetting(11, $this->tree['union']);

    expect(setting('demo.limit', $this->tree['branch']))->toBe(11);
});

it('names the level whose value wins', function () {
    $settings = app(SettingsRepository::class);
    expect($settings->source('demo.limit', $this->tree['branch']))->toBeNull();

    putSetting(9);
    expect($settings->source('demo.limit', $this->tree['branch']))->toBeInstanceOf(PlatformScope::class);

    putSetting(12, $this->tree['council']);
    expect($settings->source('demo.limit', $this->tree['branch'])?->settingScopeId())->toBe($this->tree['council']->id);

    putSetting(20, $this->tree['branch']);
    expect($settings->source('demo.limit', $this->tree['branch'])?->settingScopeId())->toBe($this->tree['branch']->id);

    putSetting(7, $this->tree['union'], lock: true);
    expect($settings->source('demo.limit', $this->tree['branch'])?->settingScopeId())->toBe($this->tree['union']->id)
        ->and($this->tree['union']->settingScopeLabel())->toBe($this->tree['union']->name)
        ->and((new PlatformScope)->settingScopeLabel())->toBe('the platform');
});
