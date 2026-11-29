<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

it('shows the first name, the card with member ID and valid-until date, the offline line and Start saving', function () {
    $member = $this->joinedMember('verified', $this->tree['branch']);
    $member->forceFill(['member_no' => 'XX-LA-000042', 'card_no' => 'K7QM2XPA9DRT4WNC', 'recheck_due_at' => CarbonImmutable::parse('2027-12-14 10:00:00', 'UTC')])->save();
    $user = $member->user()->firstOrFail();
    $user->forceFill(['name' => 'Amina Okafor'])->save();
    $this->asMember($user);

    $this->get('/app/join/done')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">You&#039;re in, Amina!</h1>', false)
        ->assertSee('Medical and Health Workers Union confirmed you. Here&#039;s your member card.', false)
        ->assertSee('class="mcard"', false)
        ->assertSee('Confirmed member')
        ->assertSee('Amina Okafor')
        ->assertSee('Medical and Health Workers Union · LASUTH Branch')
        ->assertSee('Member ID')
        ->assertSee('<span class="mono strong">XX-LA-000042</span>', false)
        ->assertSee('Valid until')
        ->assertSee('14 Dec 2027')
        ->assertSee('<div class="qrmini"><svg class="qr" role="img" aria-label="Member QR code"', false)
        ->assertSee('Your card works without data. Find it under Card at any time.')
        ->assertSee('href="'.url('/app').'"', false)
        ->assertSee('Start saving')
        ->assertSee('data-help="members.join.done"', false);
});

it('escapes the union name', function () {
    $this->tree['union']->forceFill(['name' => 'Union <i>One</i>'])->save();
    $this->asJoinedMember('verified', $this->tree['branch']);

    $this->get('/app/join/done')->assertSee('Union &lt;i&gt;One&lt;/i&gt;', false)->assertDontSee('<i>One</i>', false);
});

it('sends a member who is not verified to /app', function (string $status) {
    $this->asJoinedMember($status, $this->tree['branch']);

    $this->get('/app/join/done')->assertRedirect('/app');
})->with(['pending', 'rejected', 'lapsed']);
