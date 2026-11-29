<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Support\MemberTabs;

dataset('tabs', [
    'home' => ['/app', 'home'],
    'deals' => ['/app/deals', 'deals'],
    'card' => ['/app/card', 'card'],
    'wallet' => ['/app/wallet', 'wallet'],
    'me' => ['/app/me', 'me'],
]);

it('needs a member on every tab', function (string $path) {
    $this->get($path)->assertRedirect('/sign-in');
})->with('tabs');

it('draws the tab bar: five items, the third is the centre tab, the current one is marked', function (string $path, string $key) {
    // Home needs a member record (S3.11); the other tabs do not.
    $path === '/app' ? $this->asJoinedMember() : $this->asMember();
    $html = $this->get($path)->assertOk()
        ->assertSee('data-help="members.'.$key.'"', false)
        ->getContent();

    preg_match('/<nav class="tabbar"[^>]*>(.*?)<\/nav>/s', $html, $nav);
    preg_match_all('/<a [^>]*>/', $nav[1] ?? '', $links);
    expect($links[0])->toHaveCount(5)
        ->and($links[0][2])->toContain('tab-card')
        ->and(substr_count($nav[1], 'aria-current="page"'))->toBe(1);

    $index = array_search($key, array_column(MemberTabs::items(), 'key'), true);
    expect($links[0][$index])->toContain('aria-current="page"');
})->with('tabs');

it('sends a member with no record from /app to /app/join/union', function () {
    $this->asMember();

    $this->get('/app')->assertRedirect('/app/join/union');
});

it('lists the tabs in order with the prototype icons', function () {
    expect(array_column(MemberTabs::items(), 'key'))->toBe(['home', 'deals', 'card', 'wallet', 'me'])
        ->and(array_column(MemberTabs::items(), 'icon'))->toBe(['home', 'tag', 'qr', 'wallet', 'user'])
        ->and(array_column(MemberTabs::items(), 'label'))->toBe(['Home', 'Deals', 'Card', 'Wallet', 'Me']);
});

it('shows the brand name in the top bar and a hidden offline bar', function () {
    $this->asJoinedMember();

    $this->get('/app')->assertOk()
        ->assertSee('<header class="topbar"', false)
        ->assertSee('<b>'.e((string) brand('name')).'</b>', false)
        ->assertSee('data-offline-bar hidden', false)
        ->assertDontSee('aria-label="Help"', false);
});

it('shows each placeholder text', function () {
    // Home needs a member record (S3.11).
    $user = $this->joinedMember()->user()->firstOrFail();
    $user->forceFill(['name' => 'Amina Okafor'])->save();
    $this->asMember($user);

    // S3.17: Home greets by first name and shows the savings record instead of the placeholder.
    $this->get('/app')->assertSee('Hello, Amina')->assertSee('You saved this month');
    $this->get('/app/deals')->assertSee('<h1', false)->assertSee('Deals for your union show here soon.');
    $this->get('/app/card')->assertSee('Your card')->assertSee('class="mcard"', false);
    $this->get('/app/wallet')->assertSee('Wallet')->assertSee('Your wallet balance and history show here.');
});

it('says Hello without a name', function () {
    // Home needs a member record (S3.11).
    $user = $this->joinedMember()->user()->firstOrFail();
    $user->forceFill(['name' => null])->save();
    $this->asMember($user);

    $this->get('/app')->assertSee('>Hello<', false)->assertDontSee('Hello,');
});

it('lists security with the device count, language, appearance and sign out on Me', function () {
    $this->asMember();

    $this->get('/app/me')->assertOk()
        ->assertSee('Security and devices')
        ->assertSee('Signed in on 1 device')
        ->assertSee('href="'.route('identity.security').'"', false)
        ->assertSee('Language')
        ->assertSee('English')
        ->assertSee('href="'.route('members.welcome').'"', false)
        ->assertSee('Appearance')
        ->assertSeeInOrder(['Match my phone', 'Light', 'Dark'])
        ->assertSee('action="'.route('core.theme').'"', false)
        ->assertSee('action="'.route('identity.sign_out').'"', false)
        ->assertSee('Sign out');
});

it('shows a brand rename on the next request', function () {
    $this->asJoinedMember();
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Workers Plus');

    $this->get('/app')->assertSee('<b>Workers Plus</b>', false);
});
