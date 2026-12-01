<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\AttachReferral;
use Modules\Members\Actions\EnsureReferralCode;
use Modules\Members\Actions\LapseMember;
use Modules\Members\Actions\RecheckMember;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->referrer = $this->joinedMember('verified', $this->tree['branch']);
    $this->code = app(EnsureReferralCode::class)->handle($this->referrer);
});

function referredPerson(Tests\TestCase $test): array
{
    $tree = (fn () => $this->tree)->call($test);
    $code = (fn () => $this->code)->call($test);
    $user = (fn () => $this->member(['phone_e164' => '+2348034127790', 'name' => 'Ada Okafor']))->call($test);
    $verification = app(SubmitStaffNumber::class)->handle($user, new StaffNumberProof($tree['union'], $tree['branch'], 'LS-48121', 'Ada', 'Okafor'));
    $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->sole();
    $referral = app(AttachReferral::class)->handle($member, $code);

    return [$member, $verification, $referral];
}

it('confirms the referral when the union approves', function () {
    [, $verification, $referral] = referredPerson($this);
    expect($referral?->status)->toBe(ReferralStatus::Joined);

    $admin = $this->orgUser($this->tree['union'], ['members.approvals.manage']);
    app(ApproveMember::class)->handle($admin, $verification);

    expect($referral->refresh()->status)->toBe(ReferralStatus::Confirmed)
        ->and($referral->confirmed_at)->not->toBeNull();
});

it('leaves a void row void', function () {
    [, $verification, $referral] = referredPerson($this);
    $referral->forceFill(['status' => ReferralStatus::Void, 'void_reason' => ReferralVoid::Cap])->save();

    app(ApproveMember::class)->handle($this->orgUser($this->tree['union'], ['members.approvals.manage']), $verification);

    expect($referral->refresh()->status)->toBe(ReferralStatus::Void)
        ->and($referral->confirmed_at)->toBeNull();
});

it('voids the joined rows of a referrer who lapses', function () {
    [, , $joined] = referredPerson($this);
    $confirmed = Referral::factory()->create(['referrer_member_id' => $this->referrer->id, 'status' => ReferralStatus::Confirmed, 'confirmed_at' => now()]);

    $review = app(RecheckMember::class)->handle($this->referrer, 'due');
    app(LapseMember::class)->handle($review);

    expect($joined->refresh()->status)->toBe(ReferralStatus::Void)
        ->and($joined->void_reason)->toBe(ReferralVoid::ReferrerEnded)
        ->and($confirmed->refresh()->status)->toBe(ReferralStatus::Confirmed);
});

it('writes no ledger or wallet rows', function () {
    [, $verification] = referredPerson($this);
    app(ApproveMember::class)->handle($this->orgUser($this->tree['union'], ['members.approvals.manage']), $verification);

    $tables = collect(DB::select('SELECT tablename FROM pg_tables WHERE schemaname = current_schema()'))->pluck('tablename');
    expect($tables->filter(fn (string $t) => str_contains($t, 'ledger') || str_contains($t, 'wallet'))->all())->toBe([])
        ->and(Referral::query()->sole()->reward_tx_id)->toBeNull()
        ->and(Referral::query()->sole()->status)->toBe(ReferralStatus::Confirmed);
});
