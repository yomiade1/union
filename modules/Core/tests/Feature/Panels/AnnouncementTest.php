<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;

function announce(bool $enabled, string $text): void
{
    app(UpdateSetting::class)->handle('system', 'core.announcement.text', $text);
    app(UpdateSetting::class)->handle('system', 'core.announcement.enabled', $enabled);
}

it('shows the banner with the text escaped when enabled', function () {
    announce(true, '<script>alert(1)</script> Offices close at 2pm');

    $this->get('/')->assertOk()
        ->assertSee('Offices close at 2pm')
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $this->get('/admin/login')->assertOk()->assertSee('Offices close at 2pm');
});

it('hides the banner when disabled', function () {
    announce(false, 'Offices close at 2pm');

    $this->get('/')->assertOk()->assertDontSee('Offices close at 2pm');
});
