<?php

declare(strict_types=1);

it('renders one input with decorative boxes to match the length', function () {
    $html = (string) $this->blade('<x-ui.field id="code" label="6-digit code"><x-ui.code-input :length="6" /></x-ui.field>');

    expect(substr_count($html, '<input'))->toBe(1)
        ->and($html)->toContain('class="mono"')
        ->toContain('id="code"')
        ->toContain('name="code"')
        ->toContain('inputmode="numeric"')
        ->toContain('autocomplete="one-time-code"')
        ->toContain('pattern="[0-9]*"')
        ->toContain('maxlength="6"')
        ->toContain('<div class="boxes" aria-hidden="true">')
        ->and(substr_count($html, '<span></span>'))->toBe(6);

    $four = (string) $this->blade('<x-ui.field id="pin" label="PIN"><x-ui.code-input :length="4" /></x-ui.field>');
    expect(substr_count($four, '<span></span>'))->toBe(4)
        ->and($four)->toContain('maxlength="4"');
});
