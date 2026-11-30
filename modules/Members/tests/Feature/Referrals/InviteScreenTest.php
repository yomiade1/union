<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Actions\ClaimFamilyInvite;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\Referral;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->member = $this->joinedMember('verified', $this->tree['branch']);
    $this->asMember($this->member->user()->firstOrFail());
});

it('shows the link, copy row, WhatsApp link, counts and rewards waiting', function () {
    Referral::factory()->create(['referrer_member_id' => $this->member->id, 'status' => ReferralStatus::Joined]);
    Referral::factory()->count(2)->create(['referrer_member_id' => $this->member->id, 'status' => ReferralStatus::Confirmed, 'reward_kobo' => 20000, 'confirmed_at' => now()]);
    Referral::factory()->create(['referrer_member_id' => $this->member->id, 'status' => ReferralStatus::Void, 'void_reason' => ReferralVoid::Cap]);

    $response = $this->get('/app/me/invite')->assertOk();
    $code = (string) $this->member->refresh()->referral_code;
    $link = url('/j/'.$code);

    expect($code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{8}$/');
    $response->assertSee('You both get ₦200')
        ->assertSee('When a co-worker joins and makes a first purchase, we add ₦200 to each wallet.')
        ->assertSee('Your invite link')
        ->assertSee('class="copyrow"', false)
        ->assertSee('<span class="mono" x-ref="value">'.$link.'</span>', false)
        ->assertSee('Share on WhatsApp')
        ->assertSee('href="https://wa.me/?text='.rawurlencode('Join me on '.brand('name').'. Union members save on airtime, data and shopping: '.$link).'"', false)
        ->assertSeeInOrder(['Joined', '3', 'Confirmed by their union', '2', 'Rewards waiting', '₦400'])
        ->assertSee('Your co-worker must be in a union that works with us. 1 reward for each person.')
        ->assertSee('href="'.url('/app/me').'"', false)
        ->assertSee('data-help="members.invite"', false);
});

it('shows the invite row on Me only while referrals are on', function () {
    $this->get('/app/me')->assertOk()
        ->assertSee('data-me="invite"', false)
        ->assertSee('Invite a co-worker')
        ->assertSee('You both get ₦200')
        ->assertSee('href="'.route('members.invite').'"', false);

    app(UpdateSetting::class)->handle('system', 'members.referrals_enabled', false);
    $this->get('/app/me')->assertOk()->assertDontSee('data-me="invite"', false);
});

it('refuses family users and unconfirmed members', function () {
    app(AddFamilyMember::class)->handle($this->member, new FamilyInvite('Kemi Okafor', PhoneNumber::parse('0803 412 7701'), DependantRelation::Child));
    $family = $this->member(['phone_e164' => '+2348034127701']);
    app(ClaimFamilyInvite::class)->handle($family);
    $this->asMember($family);
    $this->get('/app/me/invite')->assertForbidden();

    $this->asJoinedMember('pending', $this->tree['branch']);
    $this->get('/app/me/invite')->assertForbidden();
});

it('is hidden when referrals are off', function () {
    app(UpdateSetting::class)->handle('system', 'members.referrals_enabled', false);

    $this->get('/app/me/invite')->assertNotFound();
});

it('runs at most 8 queries', function () {
    Referral::factory()->count(3)->create(['referrer_member_id' => $this->member->id]);
    $this->get('/app/me/invite')->assertOk();

    $this->assertQueryCountBelow(8, fn () => $this->get('/app/me/invite')->assertOk());
});
