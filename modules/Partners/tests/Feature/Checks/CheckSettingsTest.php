<?php

declare(strict_types=1);

use App\Support\Settings\InvalidSettingValue;
use Modules\Core\Actions\UpdateSetting;

it('keeps the review score below the pass score when either is saved', function () {
    $update = app(UpdateSetting::class);

    expect(fn () => $update->handle('system', 'partners.checks.name_review', 85))->toThrow(InvalidSettingValue::class)
        ->and(fn () => $update->handle('system', 'partners.checks.name_pass', 60))->toThrow(InvalidSettingValue::class);

    $update->handle('system', 'partners.checks.name_review', 70);
    $update->handle('system', 'partners.checks.name_pass', 75);
    expect(setting('partners.checks.name_review'))->toBe(70)
        ->and(setting('partners.checks.name_pass'))->toBe(75);

    expect(fn () => $update->handle('system', 'partners.checks.name_review', 80))
        ->toThrow(InvalidSettingValue::class, 'Enter a score below the pass score (75).');
    expect(fn () => $update->handle('system', 'partners.checks.name_pass', 70))
        ->toThrow(InvalidSettingValue::class, 'Enter a score above the review score (70).');
});

it('registers the check settings with their defaults', function () {
    expect(setting('partners.checks.driver'))->toBe('fake')
        ->and(setting('partners.checks.timeout_seconds'))->toBe(5)
        ->and(setting('partners.checks.per_partner_per_day'))->toBe(10)
        ->and(setting('partners.checks.name_pass'))->toBe(85)
        ->and(setting('partners.checks.name_review'))->toBe(60)
        ->and(setting('partners.checks.cost_kobo.cac'))->toBe(0)
        ->and(setting('partners.checks.cost_kobo.nin'))->toBe(0);
});
