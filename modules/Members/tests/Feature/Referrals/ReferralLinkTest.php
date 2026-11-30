<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Actions\EnsureReferralCode;
use Modules\Members\Support\ReferralCookie;

beforeEach(function () {
    $this->referrer = $this->joinedMember('verified', null, ['member_no' => 'ITU-LA-100001']);
    $this->code = app(EnsureReferralCode::class)->handle($this->referrer);
});

it('sets the cookie for a good code and redirects to welcome', function () {
    $response = $this->get('/j/'.$this->code)->assertRedirect('/welcome');

    $response->assertCookie(ReferralCookie::NAME, $this->code);
    $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === ReferralCookie::NAME);
    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(29)->timestamp)
        ->and($cookie->getExpiresTime())->toBeLessThanOrEqual(now()->addDays(30)->timestamp + 5)
        // Encrypted: the browser never holds the code in clear.
        ->and($cookie->getValue())->not->toBe($this->code);
});

it('gives the same redirect with no cookie for an unknown code, an unconfirmed referrer or referrals off', function () {
    $this->get('/j/ABCDEFGH')->assertRedirect('/welcome')->assertCookieMissing(ReferralCookie::NAME);

    $pending = $this->joinedMember('pending');
    $pendingCode = app(EnsureReferralCode::class)->handle($pending);
    $this->get('/j/'.$pendingCode)->assertRedirect('/welcome')->assertCookieMissing(ReferralCookie::NAME);

    app(UpdateSetting::class)->handle('system', 'members.referrals_enabled', false);
    $this->get('/j/'.$this->code)->assertRedirect('/welcome')->assertCookieMissing(ReferralCookie::NAME);
});

it('404s a code that is not 8 Crockford characters', function () {
    $this->get('/j/abcdefgh')->assertNotFound();
    $this->get('/j/ILOUILOU')->assertNotFound();
    $this->get('/j/ABC')->assertNotFound();
});

it('limits the route to 30 a minute per address', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->get('/j/ABCDEFGH')->assertRedirect('/welcome');
    }

    $this->get('/j/ABCDEFGH')->assertStatus(429);
});

it('makes a random code with no name or number in it, once', function () {
    expect($this->code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{8}$/')
        ->and(app(EnsureReferralCode::class)->handle($this->referrer->refresh()))->toBe($this->code)
        ->and($this->referrer->referral_code)->toBe($this->code);

    $name = mb_strtoupper((string) $this->referrer->user()->firstOrFail()->name);
    foreach (preg_split('/\s+/', $name) ?: [] as $part) {
        if (mb_strlen($part) >= 3) {
            expect($this->code)->not->toContain(mb_substr($part, 0, 3));
        }
    }
    expect($this->code)->not->toContain((string) $this->referrer->member_no);
});
