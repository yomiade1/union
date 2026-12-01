<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;

beforeEach(function () {
    $this->asMember();
});

it('lists only the contact details that are set', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_phone', '+2348034127756');

    $this->get('/app/contact')->assertOk()
        ->assertSee('<h1 class="tt" tabindex="-1">Contact us</h1>', false)
        ->assertSee('href="tel:+2348034127756"', false)
        ->assertSee('0803 412 7756')
        ->assertDontSee('wa.me')
        ->assertDontSee('mailto:')
        ->assertDontSee('Contact details are coming soon.')
        ->assertSee('We will never ask for your bank PIN, card PIN or password.')
        ->assertSee('data-help="members.contact"', false);
});

it('shows an empty state when no contact detail is set', function () {
    $this->get('/app/contact')->assertOk()
        ->assertSee('Contact details are coming soon.')
        ->assertDontSee('tel:')
        ->assertDontSee('mailto:');
});

it('links the phone, WhatsApp and email', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_phone', '+2348034127756');
    app(UpdateSetting::class)->handle('system', 'brand.whatsapp_number', '+2348091234567');
    app(UpdateSetting::class)->handle('system', 'brand.support_email', 'help@example.com');

    $html = (string) $this->get('/app/contact')->assertOk()->getContent();

    expect($html)->toContain('href="tel:+2348034127756"')
        ->toContain('href="https://wa.me/2348091234567"')
        ->toContain('href="mailto:help@example.com"')
        ->toContain('help@example.com');
    preg_match('/<a [^>]*href="https:\/\/wa\.me[^>]*>/', $html, $wa);
    expect($wa[0] ?? '')->toContain('rel="noopener"')->toContain('target="_blank"');
});

it('goes back to the member page the person came from, or to Me', function () {
    $this->get('/app/contact')->assertSee('href="'.url('/app/me').'"', false);

    $this->from('/app/join/rejected')->get('/app/contact')->assertSee('href="'.url('/app/join/rejected').'"', false);
    $this->from('https://elsewhere.example/app/x')->get('/app/contact')->assertSee('href="'.url('/app/me').'"', false);
});
