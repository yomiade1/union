<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Members\Models\Member;
use Modules\Members\Support\StaffNumber;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function cardMember(Tests\TestCase $test, string $status = 'verified', array $attributes = []): Member
{
    $tree = (fn () => $this->tree)->call($test);
    $member = (fn (): Member => $this->joinedMember($status, $tree['branch'], [
        'member_no' => 'XX-LA-000042',
        'card_no' => 'K7QM2XPA9DRT4WNC',
        'recheck_due_at' => CarbonImmutable::parse('2027-10-30 10:00:00', 'UTC'),
        ...$attributes,
    ]))->call($test);
    $user = $member->user()->firstOrFail();
    $user->forceFill(['name' => 'Amina Okafor'])->save();
    (fn () => $this->asMember($user))->call($test);

    return $member;
}

it('shows a confirmed member their card, the QR and the card number', function () {
    cardMember($this);

    $this->get('/app/card')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Your card</h1>', false)
        ->assertSee('class="mcard"', false)
        ->assertSee('Confirmed member')
        ->assertSee('Amina Okafor')
        ->assertSee('Medical and Health Workers Union · LASUTH Branch')
        ->assertSee('<span class="mono strong">XX-LA-000042</span>', false)
        ->assertSee('Valid until')
        ->assertSee('30 Oct 2027')
        ->assertSee('class="qrbox"', false)
        ->assertSee('<svg', false)
        ->assertSee('aria-label="Member QR code"', false)
        ->assertSee('K7QM 2XPA 9DRT 4WNC')
        ->assertSee('Show this when a shop or your union asks for your member card.')
        ->assertSee('Your card works without data.')
        ->assertSee('data-help="members.card"', false)
        ->assertDontSee('class="qrmini"', false);
});

it('shows Retired member for a retired member with access', function () {
    cardMember($this, 'retired');

    $this->get('/app/card')->assertOk()
        ->assertSee('Retired member')
        ->assertDontSee('Confirmed member');
});

it('shows the Ready to show section with its empty state', function () {
    cardMember($this);

    $this->get('/app/card')->assertOk()
        ->assertSee('Ready to show')
        ->assertSee('Codes for the deals you saved. Open one at the till.')
        ->assertSee('Deals you save show here, ready to open at the till.');
});

it('shows the re-check line, and leaves it out with no end date', function () {
    $member = cardMember($this);

    $this->get('/app/card')->assertSee('Your union checks your membership again each year. Next check: 30 Oct 2027.');

    $member->forceFill(['recheck_due_at' => null])->save();
    $this->get('/app/card')->assertOk()
        ->assertSee('No end date')
        ->assertDontSee('Next check:');
});

it('shows each other standing its state and link', function (string $status, string $text, string $link) {
    cardMember($this, $status);

    $this->get('/app/card')->assertOk()
        ->assertSee($text)
        ->assertSee('href="'.url($link).'"', false)
        ->assertDontSee('class="mcard"', false)
        ->assertDontSee('<svg class="qr"', false);
})->with([
    'pending' => ['pending', 'See where your union is', '/app/join/pending'],
    'rejected' => ['rejected', 'Your union could not confirm you, so there is no card yet.', '/app/join/rejected'],
    'lapsed' => ['lapsed', 'Your card has stopped. Confirm you\'re still a member to use it again.', '/app/join/prove'],
]);

it('asks a person with no member record to join their union', function () {
    $this->asMember();

    $this->get('/app/card')->assertOk()
        ->assertSee('Your member card shows here once your union confirms you.')
        ->assertSee('Join your union')
        ->assertSee('href="'.url('/app/join/union').'"', false);
});

it('marks Card current in the tab bar', function () {
    cardMember($this);

    $html = (string) $this->get('/app/card')->getContent();
    preg_match('/<nav class="tabbar"[^>]*>(.*?)<\/nav>/s', $html, $nav);
    preg_match_all('/<a [^>]*>/', $nav[1] ?? '', $links);
    expect($links[0][2])->toContain('tab-card')->toContain('aria-current="page"');
});

it('shows no phone or staff number', function () {
    $member = cardMember($this, 'verified', [
        'staff_no' => 'LS-48121',
        'staff_no_hash' => StaffNumber::hash('LS-48121', $this->tree['union']),
    ]);
    $phone = (string) $member->user()->firstOrFail()->phone_e164;

    $this->get('/app/card')->assertOk()
        ->assertDontSee('48121')
        ->assertDontSee($phone)
        ->assertDontSee(substr($phone, -7));
});

it('is sent with no-store', function () {
    cardMember($this);

    expect((string) $this->get('/app/card')->headers->get('Cache-Control'))->toContain('no-store');
});

it('shows the card in fewer than 8 queries', function () {
    cardMember($this);
    $this->get('/app/card');

    $this->assertQueryCountBelow(8, function () {
        $this->get('/app/card')->assertOk();
    });
});
