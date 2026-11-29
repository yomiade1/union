<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Jobs\LapseOverdueRechecks;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\StaffNumber;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC'));
    $this->member = $this->joinedMember('verified', $this->tree['branch'], [
        'staff_no' => '48121',
        'staff_no_hash' => StaffNumber::hash('48121', $this->tree['union']),
        'surname' => 'Okafor',
        'member_no' => 'XX-LA-000042',
        'card_no' => 'K7QM2XPA9DRT4WNC',
        'recheck_due_at' => now()->subDay(),
    ]);
    // An open yearly check, as RecheckMember leaves it.
    $this->review = MemberVerification::factory()->create([
        'member_id' => $this->member->id, 'organisation_id' => $this->member->organisation_id,
        'method' => 'recheck', 'result' => 'review', 'reason' => 'recheck_due',
    ]);
});

function lapse(): void
{
    app()->call([new LapseOverdueRechecks, 'handle']);
}

it('lapses the member after the grace days, not before', function () {
    $this->travel(29)->days();
    lapse();
    expect($this->member->refresh()->status)->toBe(MemberStatus::Verified);

    $this->travel(2)->days();
    lapse();
    expect($this->member->refresh()->status)->toBe(MemberStatus::Lapsed)
        ->and($this->review->refresh()->result)->toBe(VerificationResult::Rejected)
        ->and($this->review->reason)->toBe('recheck_expired')
        ->and($this->review->decided_at)->not->toBeNull();
});

it('reads the grace days at the member organisation', function () {
    app(UpdateSetting::class)->handle('system', 'members.recheck_grace_days', 7, $this->tree['union']);

    $this->travel(8)->days();
    lapse();

    expect($this->member->refresh()->status)->toBe(MemberStatus::Lapsed);
});

it('texts the member and audits the lapse as system', function () {
    $this->travel(31)->days();
    lapse();
    lapse();

    $this->sms->assertSentCount(1);
    $text = $this->sms->sent()[0]->text;
    expect($text)->toContain('Medical and Health Workers Union could not confirm you\'re still a member, so your card has stopped.')
        ->not->toContain('http')->and(mb_strlen($text))->toBeLessThanOrEqual(160);

    $entry = AuditEntry::query()->where('action', 'members.member.lapsed')->sole();
    expect($entry->actor_label)->toBe('system')
        ->and($entry->meta)->toEqual(['reason' => 'recheck_expired'])
        ->and($entry->subject_id)->toBe((string) $this->member->id);
});

it('keeps the member confirmed when the union approves in time', function () {
    $admin = $this->orgUser($this->tree['union'], ['members.approvals.manage']);
    $this->travel(10)->days();

    app(ApproveMember::class)->handle($admin, $this->review);

    $this->member->refresh();
    expect($this->member->status)->toBe(MemberStatus::Verified)
        ->and($this->member->recheck_due_at?->equalTo(now()->addMonths(12)))->toBeTrue();

    $this->travel(40)->days();
    lapse();
    expect($this->member->refresh()->status)->toBe(MemberStatus::Verified);
});

it('lets a lapsed member prove again and keeps their member ID and card', function () {
    $this->travel(31)->days();
    lapse();
    $user = $this->member->user()->firstOrFail();
    expect(MemberAccess::standing($user))->toBe(MemberStanding::Lapsed);

    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    app(SubmitStaffNumber::class)->handle($user, new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));

    $member = Member::query()->withoutGlobalScopes()->findOrFail($this->member->id);
    expect($member->status)->toBe(MemberStatus::Verified)
        ->and($member->member_no)->toBe('XX-LA-000042')
        ->and($member->card_no)->toBe('K7QM2XPA9DRT4WNC')
        ->and(MemberAccess::standing($user))->toBe(MemberStanding::Verified);
});

it('leaves reviews that are not re-checks alone', function () {
    $pending = $this->joinedMember('pending', $this->tree['branch']);
    $waiting = MemberVerification::factory()->create([
        'member_id' => $pending->id, 'organisation_id' => $pending->organisation_id,
        'method' => 'list_match', 'result' => 'review', 'reason' => 'surname_mismatch',
    ]);

    $this->travel(60)->days();
    lapse();

    expect($waiting->refresh()->result)->toBe(VerificationResult::Review)
        ->and($pending->refresh()->status)->toBe(MemberStatus::Pending);
});

it('is scheduled daily at 03:50 Lagos time on the bulk queue', function () {
    expect((new LapseOverdueRechecks)->queue)->toBe('bulk');

    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, 'LapseOverdueRechecks'));
    expect($event?->expression)->toBe('50 3 * * *')
        ->and($event?->timezone)->toBe('Africa/Lagos');
});
