<?php

declare(strict_types=1);

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingsRepository;
use App\Support\Settings\UnknownSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Core\Actions\UpdateSetting;
use Tests\Fixtures\Settings\FakeScope;

beforeEach(function () {
    $this->useSettingsModules('settings');
    $this->union = new FakeScope('union', 7);
    $this->branch = new FakeScope('branch', 70, $this->union);
});

function storeRawSetting(string $key, mixed $value, string $type = 'platform', ?int $id = null, bool $locked = false): void
{
    DB::table('settings')->insert([
        'key' => $key,
        'scope_type' => $type,
        'scope_id' => $id,
        'value' => json_encode($value),
        'locked' => $locked,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function settingsRepo(): SettingsRepository
{
    return app(SettingsRepository::class);
}

it('returns the default', function () {
    expect(settingsRepo()->get('demo.limit'))->toBe(5)
        ->and(settingsRepo()->get('demo.api_token'))->toBeNull();
});

it('returns the stored platform value', function () {
    storeRawSetting('demo.limit', 9);

    expect(settingsRepo()->get('demo.limit'))->toBe(9)
        ->and(settingsRepo()->get('demo.limit', new PlatformScope))->toBe(9)
        ->and(settingsRepo()->get('demo.limit', $this->branch))->toBe(9);
});

it('lets the nearest scope win', function () {
    storeRawSetting('demo.limit', 9);
    storeRawSetting('demo.limit', 12, 'union', 7);

    expect(settingsRepo()->get('demo.limit', $this->union))->toBe(12)
        ->and(settingsRepo()->get('demo.limit', $this->branch))->toBe(12)
        ->and(settingsRepo()->get('demo.limit', new FakeScope('union', 8)))->toBe(9);

    storeRawSetting('demo.limit', 20, 'branch', 70);
    settingsRepo()->forget('demo.limit');

    expect(settingsRepo()->get('demo.limit', $this->branch))->toBe(20);
});

it('lets a locked ancestor win', function () {
    storeRawSetting('demo.limit', 9, locked: true);
    storeRawSetting('demo.limit', 12, 'union', 7);
    storeRawSetting('demo.limit', 20, 'branch', 70);

    expect(settingsRepo()->get('demo.limit', $this->branch))->toBe(9)
        ->and(settingsRepo()->get('demo.limit', $this->union))->toBe(9);
});

it('ignores a value stored at a scope the definition does not allow', function () {
    storeRawSetting('demo.platform_only', 3, 'union', 7);

    expect(settingsRepo()->get('demo.platform_only', $this->union))->toBe(1);
});

it('stores sensitive values encrypted and reads them decrypted', function () {
    app(UpdateSetting::class)->handle('system', 'demo.api_token', 'tok-plain-value');

    $raw = DB::table('settings')->where('key', 'demo.api_token')->value('value');
    $stored = json_decode((string) $raw, true);

    expect((string) $raw)->not->toContain('tok-plain-value')
        ->and($stored)->toHaveKey('enc')
        ->and(json_decode(Crypt::decryptString($stored['enc']), true))->toBe('tok-plain-value')
        ->and(settingsRepo()->get('demo.api_token'))->toBe('tok-plain-value');
});

it('throws on an unknown key', function () {
    settingsRepo()->get('demo.nothing');
})->throws(UnknownSetting::class);

it('caches the resolved value', function () {
    storeRawSetting('demo.limit', 9);
    settingsRepo()->get('demo.limit', $this->branch);

    $this->assertQueryCountBelow(0, function () {
        expect(settingsRepo()->get('demo.limit', $this->branch))->toBe(9);
    });
});
