<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Models\Device;
use Modules\Members\Actions\AttachReferral;
use Modules\Members\Actions\EnsureReferralCode;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Members\Support\JoinSession;
use Modules\Members\Support\ReferralCookie;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->referrer = $this->joinedMember('verified', $this->tree['branch']);
    $this->code = app(EnsureReferralCode::class)->handle($this->referrer);
});

function joinWithCookie(Tests\TestCase $test, string $code, string $staffNo = 'LS-48121'): Member
{
    $tree = (fn () => $this->tree)->call($test);
    $user = (fn () => $this->asMember())->call($test);
    $test->withSession([JoinSession::KEY => ['union' => $tree['union']->id, 'branch' => $tree['branch']->id]])
        ->withCookie(ReferralCookie::NAME, $code)
        ->post('/app/join/prove', ['first_name' => 'Ada', 'surname' => 'Okafor', 'staff_no' => $staffNo])
        ->assertRedirect('/app/join/consent')
        ->assertCookieExpired(ReferralCookie::NAME);

    return Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->sole();
}

it('records a joined referral with the reward amount when a person joins with the cookie', function () {
    app(UpdateSetting::class)->handle('system', 'members.referral_reward_kobo', 35000);

    $member = joinWithCookie($this, $this->code);

    $referral = Referral::query()->sole();
    expect($referral->referrer_member_id)->toBe($this->referrer->id)
        ->and($referral->referred_user_id)->toBe($member->user_id)
        ->and($referral->status)->toBe(ReferralStatus::Joined)
        ->and($referral->void_reason)->toBeNull()
        ->and($referral->reward_kobo)->toBe(35000)
        ->and($referral->reward_tx_id)->toBeNull()
        ->and($member->referred_by_member_id)->toBe($this->referrer->id);
});

it('confirms the referral at once when the person is matched on joining', function () {
    $this->memberList($this->tree['union'], [['LS48121', 'Okafor']]);

    joinWithCookie($this, $this->code);

    expect(Referral::query()->sole()->status)->toBe(ReferralStatus::Confirmed)
        ->and(Referral::query()->sole()->confirmed_at)->not->toBeNull();
});

it('ignores the person\'s own code', function () {
    $user = $this->referrer->user()->firstOrFail();
    $this->referrer->forceFill(['status' => 'pending'])->save();

    expect(app(AttachReferral::class)->handle($this->referrer, $this->code))->toBeNull()
        ->and(Referral::query()->count())->toBe(0)
        ->and($user->id)->toBe($this->referrer->user_id);
});

it('ignores a second referral for the same person', function () {
    $member = joinWithCookie($this, $this->code);
    $other = $this->joinedMember('verified', $this->tree['branch']);
    $otherCode = app(EnsureReferralCode::class)->handle($other);

    expect(app(AttachReferral::class)->handle($member, $otherCode))->toBeNull()
        ->and(Referral::query()->count())->toBe(1)
        ->and($member->refresh()->referred_by_member_id)->toBe($this->referrer->id);
});

it('ignores unknown codes, unconfirmed referrers and referrals off', function () {
    $person = $this->joinedMember('pending', $this->tree['branch']);
    $pending = $this->joinedMember('pending', $this->tree['branch']);
    $pendingCode = app(EnsureReferralCode::class)->handle($pending);

    expect(app(AttachReferral::class)->handle($person, 'ABCDEFGH'))->toBeNull()
        ->and(app(AttachReferral::class)->handle($person, $pendingCode))->toBeNull()
        ->and(app(AttachReferral::class)->handle($person, 'not a code'))->toBeNull();

    app(UpdateSetting::class)->handle('system', 'members.referrals_enabled', false);
    expect(app(AttachReferral::class)->handle($person, $this->code))->toBeNull()
        ->and(Referral::query()->count())->toBe(0);
});

it('records a referral from the same device as void', function () {
    $person = $this->joinedMember('pending', $this->tree['branch']);
    $hash = str_repeat('a', 64);
    foreach ([$this->referrer->user_id, $person->user_id] as $userId) {
        $device = new Device;
        $device->forceFill(['user_id' => $userId, 'device_hash' => $hash, 'token_hash' => str_repeat('b', 64),
            'kind' => 'android', 'label' => 'Android phone', 'last_seen_at' => now()])->save();
    }

    $referral = app(AttachReferral::class)->handle($person, $this->code);

    expect($referral?->status)->toBe(ReferralStatus::Void)
        ->and($referral?->void_reason)->toBe(ReferralVoid::SameDevice)
        ->and($person->refresh()->referred_by_member_id)->toBe($this->referrer->id);
});

it('records the referral over the monthly cap as void', function () {
    app(UpdateSetting::class)->handle('system', 'members.referral.max_per_month', 20);
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00', 'Africa/Lagos'));
    // One from last month does not count.
    $old = $this->joinedMember('pending', $this->tree['branch']);
    app(AttachReferral::class)->handle($old, $this->code);
    Referral::query()->update(['created_at' => Carbon::parse('2026-11-30 22:00', 'Africa/Lagos')]);

    for ($i = 0; $i < 20; $i++) {
        $referral = app(AttachReferral::class)->handle($this->joinedMember('pending', $this->tree['branch']), $this->code);
        expect($referral?->status)->toBe(ReferralStatus::Joined);
    }

    $over = app(AttachReferral::class)->handle($this->joinedMember('pending', $this->tree['branch']), $this->code);

    expect($over?->status)->toBe(ReferralStatus::Void)
        ->and($over?->void_reason)->toBe(ReferralVoid::Cap)
        ->and(Referral::query()->count())->toBe(22);
});

it('forgets the cookie after a payslip too, and keeps it off the next request', function () {
    $user = $this->asMember();
    $this->withSession([JoinSession::KEY => ['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id]])
        ->withCookie(ReferralCookie::NAME, $this->code)
        ->post('/app/join/prove/payslip', ['first_name' => 'Ada', 'surname' => 'Okafor', 'consent' => '1', 'payslip' => $this->payslipUpload()])
        ->assertRedirect('/app/join/consent')
        ->assertCookieExpired(ReferralCookie::NAME);

    expect(Referral::query()->sole()->referred_user_id)->toBe($user->id);
});

it('ignores a refused proof and keeps the cookie', function () {
    $this->asMember();
    $this->withSession([JoinSession::KEY => ['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id]])
        ->withCookie(ReferralCookie::NAME, $this->code)
        ->post('/app/join/prove', ['first_name' => 'Ada', 'surname' => '', 'staff_no' => 'LS-48121'])
        ->assertSessionHasErrors('surname')
        ->assertCookieMissing(ReferralCookie::NAME);

    expect(Referral::query()->count())->toBe(0);
});
