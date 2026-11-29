<?php

declare(strict_types=1);

use App\Support\Filament\CspSafeWizard;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;

/*
 * Filament's Wizard (used by the two-factor set-up modal) writes `if` statements
 * into Alpine expressions, which the CSP-safe Alpine build cannot parse
 * (ADR-014, ADR-023). CspSafeWizard rewrites them to expressions it can.
 * Wizard.php renders inline PHP, so the vendor source is pinned here instead
 * of a view copy: when Filament changes it, check the rewrite still matches.
 */
it('makes every Wizard a CspSafeWizard', function () {
    expect(Wizard::make([Step::make('one')]))->toBeInstanceOf(CspSafeWizard::class);
});

it('rewrites the wizard expressions that the CSP-safe Alpine build cannot parse', function () {
    $html = CspSafeWizard::rewrite(implode("\n", [
        'x-on:next-wizard-step.window="if ($event.detail.key === &#039;k&#039;) goToNextStep($event.detail.step, $event.detail.currentStep)"',
        'x-on:click.capture="if ($el.hasAttribute(\'aria-disabled\')) { $event.preventDefault(); $event.stopImmediatePropagation() }"',
        'x-on:click="if (! $el.hasAttribute(\'aria-disabled\')) requestNextStep()"',
    ]));

    expect($html)->not->toContain('if (')
        ->toContain('x-on:next-wizard-step.window="$event.detail.key === &#039;k&#039; &amp;&amp; goToNextStep($event.detail.step, $event.detail.currentStep)"')
        ->toContain('x-on:click.capture="filamentStopIfDisabled($event, $el)"')
        ->toContain('x-on:click="$el.hasAttribute(\'aria-disabled\') || requestNextStep()"');
});

it('pins the Filament wizard source the rewrite was written for', function () {
    expect(hash_file('sha256', base_path('vendor/filament/schemas/src/Components/Wizard.php')))
        ->toBe(CspSafeWizard::UPSTREAM_SHA256);
});

it('defines the helper the rewritten expression calls in the panel scope', function () {
    expect(file_get_contents(resource_path('views/filament/admin/csp-scope.blade.php')))
        ->toContain('filamentStopIfDisabled: function (event, el)');
});
