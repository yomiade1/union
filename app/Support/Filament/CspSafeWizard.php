<?php

declare(strict_types=1);

namespace App\Support\Filament;

use Filament\Schemas\Components\Wizard;

/**
 * Filament's Wizard (the two-factor set-up modal uses it) writes `if`
 * statements into three Alpine expressions. The CSP-safe Alpine build
 * (ADR-014) cannot parse statements, so the Next button did nothing. This
 * subclass rewrites them to plain expressions; the click guard calls
 * filamentStopIfDisabled() from resources/views/filament/admin/csp-scope.blade.php.
 * Bound in place of Wizard in AppServiceProvider (Wizard::make() resolves from
 * the container). Wizard.php renders inline PHP, so there is no view to copy
 * (ADR-023); UPSTREAM_SHA256 pins the source this was written for.
 */
final class CspSafeWizard extends Wizard
{
    public const string UPSTREAM_SHA256 = '87b54c40cc9a81d2821853af6e60b4242d2ca9482d935a3e70effcb16294d4ba';

    public function toEmbeddedHtml(): string
    {
        return self::rewrite(parent::toEmbeddedHtml());
    }

    public static function rewrite(string $html): string
    {
        $html = (string) preg_replace(
            '/x-on:next-wizard-step\.window="if \(\$event\.detail\.key === (.+?)\) goToNextStep\(\$event\.detail\.step, \$event\.detail\.currentStep\)"/',
            'x-on:next-wizard-step.window="$event.detail.key === $1 &amp;&amp; goToNextStep($event.detail.step, $event.detail.currentStep)"',
            $html,
        );

        return str_replace(
            [
                'x-on:click.capture="if ($el.hasAttribute(\'aria-disabled\')) { $event.preventDefault(); $event.stopImmediatePropagation() }"',
                'x-on:click="if (! $el.hasAttribute(\'aria-disabled\')) requestNextStep()"',
            ],
            [
                'x-on:click.capture="filamentStopIfDisabled($event, $el)"',
                'x-on:click="$el.hasAttribute(\'aria-disabled\') || requestNextStep()"',
            ],
            $html,
        );
    }
}
