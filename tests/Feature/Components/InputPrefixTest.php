<?php

declare(strict_types=1);

it('renders the input group with a hidden prefix', function () {
    $html = (string) $this->blade('<x-ui.field id="phone" label="Phone number"><x-ui.input type="tel" prefix="+234" /></x-ui.field>');

    expect($html)->toContain('<div class="inputgroup"><span class="pre" aria-hidden="true">+234</span><input type="tel"')
        ->not->toContain('prefix=');
});

it('renders a plain input without a prefix', function () {
    expect((string) $this->blade('<x-ui.field id="name" label="Name"><x-ui.input /></x-ui.field>'))->not->toContain('inputgroup');
});
