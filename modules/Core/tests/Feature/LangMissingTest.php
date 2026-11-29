<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Modules\Core\Actions\SaveTranslation;

it('lists keys missing or still in English per module', function () {
    Artisan::call('lang:missing', ['--locale' => 'yo']);
    $output = Artisan::output();

    expect($output)->toContain('yo Core:')
        ->toContain('  core.panels.nav.system')
        // The framework files under lang/yo hold English until translated.
        ->toContain('yo App:')
        ->toContain('  validation.required')
        ->not->toContain('pcm ');
});

it('does not list a key once it has a translation', function () {
    $user = $this->staff(['core.translations.manage']);
    app(SaveTranslation::class)->handle($user, 'yo', 'core.panels.nav.system', 'Ètò');

    Artisan::call('lang:missing', ['--locale' => 'yo']);

    expect(Artisan::output())->not->toContain('  core.panels.nav.system'."\n");
});

it('exits with 1 under --fail when keys are missing', function () {
    expect(Artisan::call('lang:missing', ['--locale' => 'ha']))->toBe(0)
        ->and(Artisan::call('lang:missing', ['--locale' => 'ha', '--fail' => true]))->toBe(1)
        ->and(Artisan::call('lang:missing', ['--locale' => 'fr']))->toBe(2);
});
