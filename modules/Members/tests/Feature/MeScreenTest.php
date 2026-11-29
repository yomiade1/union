<?php

declare(strict_types=1);

use Modules\Members\Models\Member;

function meMember(Tests\TestCase $test, string $status = 'verified', ?string $name = 'Amina Okafor'): Member
{
    $member = (fn (): Member => $this->joinedMember($status, null, ['member_no' => 'XX-LA-000042']))->call($test);
    $user = $member->user()->firstOrFail();
    $user->forceFill(['name' => $name])->save();
    (fn () => $this->asMember($user))->call($test);

    return $member;
}

it('shows the avatar initials, name, union line and badge for a confirmed member', function () {
    meMember($this);

    $this->get('/app/me')->assertOk()
        ->assertSee('<span class="avatar avatar-lg" aria-hidden="true">AO</span>', false)
        ->assertSee('<h2 class="h2">Amina Okafor</h2>', false)
        ->assertSee('Medical and Health Workers Union · LASUTH Branch')
        ->assertSee('badge badge-success', false)
        ->assertSee('Confirmed member')
        ->assertSee('data-help="members.me"', false);
});

it('shows the badge for each standing', function (string $status, string $badge, string $variant) {
    meMember($this, $status);

    $this->get('/app/me')->assertOk()
        ->assertSee('badge badge-'.$variant, false)
        ->assertSee($badge);
})->with([
    'retired' => ['retired', 'Retired member', 'success'],
    'pending' => ['pending', 'Waiting for your union', 'info'],
    'rejected' => ['rejected', 'Not confirmed', 'warning'],
    'lapsed' => ['lapsed', 'Card stopped', 'warning'],
]);

it('shows no badge and no union line for a person with no record', function () {
    $user = $this->member(['name' => null]);
    $this->asMember($user);

    $this->get('/app/me')->assertOk()
        ->assertSee('<h2 class="h2">Your account</h2>', false)
        ->assertDontSee('class="badge', false)
        ->assertDontSee('Medical and Health Workers Union');
});

it('shows the Member card row only to a confirmed member', function () {
    meMember($this);

    $this->get('/app/me')->assertOk()
        ->assertSee('Member card')
        ->assertSee('XX-LA-000042')
        ->assertSee('href="'.route('members.card').'"', false);
});

it('leaves the Member card row out for other standings', function (string $status) {
    meMember($this, $status);

    $this->get('/app/me')->assertOk()->assertDontSee('Member card');
})->with(['pending', 'rejected', 'lapsed']);

it('lists the settings rows in order', function () {
    meMember($this);

    $this->get('/app/me')->assertOk()
        ->assertSeeInOrder(['Settings', 'Security and devices', 'Signed in on 1 device', 'Language', 'English', 'Appearance', 'Sign out']);
});

it('still signs out', function () {
    meMember($this);

    $this->post(route('identity.sign_out'))->assertRedirect();
    $this->assertGuest();
});

it('runs at most 8 queries for a confirmed member', function () {
    meMember($this);

    // The first request fills the settings and translation caches.
    $this->get('/app/me')->assertOk();

    $this->assertQueryCountBelow(8, fn () => $this->get('/app/me')->assertOk());
});
