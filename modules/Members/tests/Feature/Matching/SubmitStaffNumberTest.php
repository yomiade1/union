<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Events\MemberRejected;
use Modules\Members\Events\MemberVerified;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->person = $this->member();
});

function staffProof(array $tree, string $staffNo = '48121', string $surname = 'Okafor', string $first = 'Ada'): StaffNumberProof
{
    return new StaffNumberProof($tree['union'], $tree['branch'], $staffNo, $first, $surname);
}

function personMember(int $userId): Member
{
    return Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $userId)->sole();
}

it('approves a matching staff number and surname at once', function () {
    Event::fake([MemberVerified::class]);
    $this->memberList($this->tree['union'], [['48121', 'Okafor'], ['48122', 'Bello']]);

    $verification = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree, '48-121', 'OKAFOR'));

    $member = personMember($this->person->id);
    expect($verification->result)->toBe(VerificationResult::Approved)
        ->and($verification->reason)->toBe(MatchReason::Matched->value)
        ->and($verification->member_list_row_id)->not->toBeNull()
        ->and($member->status)->toBe(MemberStatus::Verified)
        ->and($member->organisation_id)->toBe($this->tree['branch']->id)
        ->and($member->union_id)->toBe($this->tree['union']->id)
        ->and($member->staff_no_hash)->toBe(StaffNumber::hash('48121', $this->tree['union']))
        ->and($member->member_no)->not->toBeNull()
        ->and($member->card_no)->not->toBeNull()
        ->and($member->recheck_due_at?->toDateString())->toBe(now()->addMonths(12)->toDateString());

    $this->sms->assertSentTo('+2348034127756', fn ($message): bool => str_contains($message->text, 'Medical and Health Workers Union confirmed you'));
    Event::assertDispatched(MemberVerified::class, fn (MemberVerified $event): bool => $event->memberId === $member->id);

    $entry = AuditEntry::query()->where('action', 'members.member.verified')->sole();
    expect($entry->actor_id)->toBeNull()
        ->and($entry->actor_label)->toBe('system')
        ->and($entry->meta)->toEqual(['method' => 'list_match', 'reason' => 'matched']);
});

it('sends a mismatch to review and sends nothing', function () {
    $this->memberList($this->tree['union'], [['48121', 'Bello']]);

    $verification = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));

    expect($verification->result)->toBe(VerificationResult::Review)
        ->and($verification->reason)->toBe(MatchReason::SurnameMismatch->value)
        ->and(personMember($this->person->id)->status)->toBe(MemberStatus::Pending)
        ->and(AuditEntry::query()->where('action', 'like', 'members.member.%')->count())->toBe(0);
    $this->sms->assertNothingSent();
});

it('rejects automatically with the no-match reason and the rejected text', function () {
    Event::fake([MemberRejected::class]);
    app(UpdateSetting::class)->handle('system', 'members.matching.not_on_list', 'reject', $this->tree['union']);
    $this->memberList($this->tree['union'], [['99999', 'Okafor']]);

    $verification = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));

    expect($verification->result)->toBe(VerificationResult::Rejected)
        ->and($verification->reason)->toBe(RejectReason::NoMatch->value)
        ->and(personMember($this->person->id)->status)->toBe(MemberStatus::Rejected);
    $this->sms->assertSentTo('+2348034127756', fn ($message): bool => str_contains($message->text, 'could not confirm you yet'));
    Event::assertDispatched(MemberRejected::class);
    expect(AuditEntry::query()->where('action', 'members.member.rejected')->sole()->meta)->toEqual(['reason' => 'no_match']);
});

it('refuses the sixth try in a day', function () {
    foreach (range(1, 5) as $try) {
        app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree, (string) (48000 + $try)));
    }

    expect(fn () => app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree, '48999')))
        ->toThrow(ProofRefused::class, ProofRefused::TOO_MANY_TRIES);

    // A new Lagos day starts the count again.
    $this->travelTo(now('Africa/Lagos')->addDay()->startOfDay()->addHour());
    expect(app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree, '48999')))->toBeInstanceOf(MemberVerification::class);
});

it('refuses a union people cannot join', function () {
    $this->tree['union']->forceFill(['status' => OrganisationStatus::Suspended])->save();

    try {
        app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));
        $this->fail('Expected a refusal.');
    } catch (ProofRefused $refused) {
        expect($refused->reason)->toBe(ProofRefused::UNION_NOT_OPEN);
    }
    expect(Member::query()->withoutGlobalScope(OrgScope::class)->count())->toBe(0);
});

it('refuses a person who is already confirmed', function () {
    $member = $this->joinedMember('verified', $this->tree['branch']);

    try {
        app(SubmitStaffNumber::class)->handle($member->user()->firstOrFail(), staffProof($this->tree));
        $this->fail('Expected a refusal.');
    } catch (ProofRefused $refused) {
        expect($refused->reason)->toBe(ProofRefused::ALREADY_CONFIRMED);
    }
});

it('withdraws the open verification when the person sends their details again', function () {
    $first = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));
    expect($first->result)->toBe(VerificationResult::Review)->and($first->reason)->toBe(MatchReason::NoList->value);

    $second = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree, '48122'));

    expect($first->refresh()->result)->toBe(VerificationResult::Withdrawn)
        ->and($first->decided_at)->not->toBeNull()
        ->and($second->result)->toBe(VerificationResult::Review)
        ->and(MemberVerification::query()->withoutGlobalScope(OrgScope::class)->count())->toBe(2)
        ->and(Member::query()->withoutGlobalScope(OrgScope::class)->count())->toBe(1);
});

it('sets the person\'s name and keeps the union as the organisation when no branch is chosen', function () {
    app(SubmitStaffNumber::class)->handle($this->person, new StaffNumberProof($this->tree['union'], null, '48121', '  Ada ', ' Okafor '));

    expect($this->person->refresh()->name)->toBe('Ada Okafor')
        ->and(personMember($this->person->id)->organisation_id)->toBe($this->tree['union']->id)
        ->and(personMember($this->person->id)->surname)->toBe('Okafor');
});

it('refuses a branch of another union', function () {
    app(SubmitStaffNumber::class)->handle($this->person, new StaffNumberProof($this->tree['union'], $this->tree['other_branch'], '48121', 'Ada', 'Okafor'));
})->throws(InvalidArgumentException::class);

it('sends a staff number another member uses to review', function () {
    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $this->joinedMember('verified', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48121', $this->tree['union'])]);

    $verification = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));

    expect($verification->result)->toBe(VerificationResult::Review)
        ->and($verification->reason)->toBe(MatchReason::StaffNoInUse->value);
});

it('reads the rules at the member\'s organisation, where the union\'s value reaches its branches', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.auto_approve', 'never', $this->tree['union']);
    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);

    $verification = app(SubmitStaffNumber::class)->handle($this->person, staffProof($this->tree));

    expect($verification->result)->toBe(VerificationResult::Review)->and($verification->reason)->toBe(MatchReason::Matched->value);
});
