<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;

it('sets the theme cookie and the member\'s choice', function () {
    $member = $this->asMember();

    $response = $this->withHeader('Referer', 'http://localhost/app/me')
        ->post('/theme', ['mode' => 'dark'])
        ->assertRedirect('/app/me');

    $cookie = $response->getCookie('theme', false);
    expect($cookie?->getValue())->toBe('dark')
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(360)->getTimestamp())
        ->and($member->refresh()->theme)->toBe('dark');
});

it('uses the member\'s choice in another browser', function () {
    $member = $this->member(['theme' => 'light']);
    app(UpdateSetting::class)->handle('system', 'theme.default_mode', 'dark');
    $this->asMember($member);

    $this->get('/app/me')->assertSee('data-theme="light"', false);
});

it('uses the default mode when the member has not chosen', function () {
    $member = $this->member();
    expect($member->refresh()->theme)->toBeNull();
    app(UpdateSetting::class)->handle('system', 'theme.default_mode', 'dark');
    $this->asMember($member);

    $this->get('/app/me')->assertSee('data-theme="dark"', false);
});

it('lets the cookie win over the saved choice', function () {
    $this->asMember($this->member(['theme' => 'light']));

    $this->withUnencryptedCookie('theme', 'dark')->get('/app/me')->assertSee('data-theme="dark"', false);
});

it('refuses a bad mode', function () {
    $this->post('/theme', ['mode' => 'pink'])->assertSessionHasErrors('mode');
});

it('works for a guest, with the cookie only', function () {
    $this->withHeader('Referer', 'http://localhost/welcome')
        ->post('/theme', ['mode' => 'light'])
        ->assertRedirect('/welcome')
        ->assertCookie('theme', 'light', false);
});
