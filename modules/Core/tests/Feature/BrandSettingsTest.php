<?php

declare(strict_types=1);

use App\Support\Settings\InvalidSettingValue;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;

it('returns the placeholder brand by default', function () {
    expect(brand())->toBe('Platform')
        ->and(brand('name'))->toBe('Platform')
        ->and(brand('short_name'))->toBe('Platform')
        ->and(brand('code'))->toBe('PL')
        ->and(brand('tagline'))->toBeNull();
});

it('returns the new name on the next call with no cache clear', function () {
    expect(brand('name'))->toBe('Platform');

    app(UpdateSetting::class)->handle('installer', 'brand.name', 'A new name');

    expect(brand('name'))->toBe('A new name');
});

it('rejects a brand code in lower case or with 5 letters', function (string $code) {
    app(UpdateSetting::class)->handle('installer', 'brand.code', $code);
})->with(['ab', 'ABCDE'])->throws(InvalidSettingValue::class);

it('audits a brand change', function () {
    app(UpdateSetting::class)->handle('installer', 'brand.code', 'NW');

    $entry = AuditEntry::query()->where('action', 'core.setting.updated')->sole();

    expect($entry->meta['key'])->toBe('brand.code')
        ->and($entry->before['value'])->toBeNull()
        ->and($entry->after['value'])->toBe('NW')
        ->and(brand('code'))->toBe('NW');
});

it('rejects a short name over 12 characters', function () {
    app(UpdateSetting::class)->handle('installer', 'brand.short_name', 'Thirteen char');
})->throws(InvalidSettingValue::class);

it('falls back to the light logo for dark panels', function () {
    app(UpdateSetting::class)->handle('installer', 'brand.logo', 'brand/logo.png');

    expect(brand('logo_dark'))->toBe('brand/logo.png');
});

it('sends only public settings to the browser', function () {
    $public = public_settings();

    expect($public)->toHaveKey('brand.name')
        ->and($public)->toHaveKey('core.announcement.enabled')
        ->and($public)->not->toHaveKey('core.maintenance.secret')
        ->and($public)->not->toHaveKey('brand.legal_name');
});
