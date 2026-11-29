<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Settings\Schema;

it('fills :brand with the current brand name', function () {
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Teachers Club');
    app(UpdateSetting::class)->handle('system', 'brand.short_name', 'TClub');
    Lang::addLines(['core.test.welcome' => 'Welcome to :brand (:brand_short).'], 'en');

    expect(__('core.test.welcome'))->toBe('Welcome to Teachers Club (TClub).');
});

it('shows a new brand name with no cache clear', function () {
    Lang::addLines(['core.test.welcome' => 'Welcome to :brand.'], 'en');
    app(UpdateSetting::class)->handle('system', 'brand.name', 'First Name');
    expect(__('core.test.welcome'))->toBe('Welcome to First Name.');

    app(UpdateSetting::class)->handle('system', 'brand.name', 'Second Name');
    expect(__('core.test.welcome'))->toBe('Welcome to Second Name.');
});

it('lets a caller pass its own brand value', function () {
    Lang::addLines(['core.test.welcome' => 'Welcome to :brand.'], 'en');

    expect(__('core.test.welcome', ['brand' => 'Somewhere else']))->toBe('Welcome to Somewhere else.')
        ->and(trans_choice('core.test.welcome', 2, ['brand' => 'Plural']))->toBe('Welcome to Plural.');
});

it('has no brand name typed in any lang file', function () {
    $words = array_unique(array_filter([
        (string) config('app.name'),
        ...array_map(
            fn (string $key): string => (string) collect(Schema::definitions())->first(fn ($d) => $d->key === $key)?->default,
            ['brand.name', 'brand.short_name', 'brand.code'],
        ),
    ]));
    $files = [...glob(base_path('lang/*/*.php')) ?: [], ...glob(base_path('modules/*/lang/*/*.php')) ?: []];
    expect($files)->not->toBeEmpty();

    $found = [];
    foreach ($files as $file) {
        $lines = require $file;
        foreach (Arr::dot(is_array($lines) ? $lines : []) as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            foreach ($words as $word) {
                if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $value) === 1 || str_contains($value, "config('app.name')")) {
                    $found[] = str_replace(base_path().'/', '', $file).": {$key} contains {$word}";
                }
            }
        }
    }

    expect($found)->toBe([]);
});
