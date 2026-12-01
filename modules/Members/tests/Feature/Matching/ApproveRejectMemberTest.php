<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\RejectMember;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Events\MemberVerified;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->admin = $this->orgUser($this->tree['union'], ['members.approvals.manage']);
    $this->pending = fn (Organisation $branch, string $staffNo = '48121'): Member => $this->joinedMember('pending', $branch, [
        'staff_no' => $staffNo,
        'staff_no_hash' => StaffNumber::hash($staffNo, $branch->union() ?? $branch),
        'surname' => 'Okafor',
    ]);
});

function waiting(Member $member, string $reason = 'surname_mismatch', string $method = 'list_match'): MemberVerification
{
    return MemberVerification::factory()->create([
        'member_id' => $member->id,
        'organisation_id' => $member->organisation_id,
        'method' => $method,
        'result' => 'review',
        'reason' => $reason,
    ]);
}

it('lets a union admin approve a review item', function () {
    Event::fake([MemberVerified::class]);
    $member = ($this->pending)($this->tree['branch']);
    $verification = waiting($member);

    $approved = app(ApproveMember::class)->handle($this->admin, $verification, 'Checked with the branch');

    expect($approved->status)->toBe(MemberStatus::Verified)
        ->and($approved->verified_by_user_id)->toBe($this->admin->id)
        ->and($approved->verified_method?->value)->toBe('list_match')
        ->and($approved->member_no)->not->toBeNull();

    $verification->refresh();
    expect($verification->result)->toBe(VerificationResult::Approved)
        ->and($verification->reviewer_id)->toBe($this->admin->id)
        ->and($verification->note)->toBe('Checked with the branch')
        ->and($verification->decided_at)->not->toBeNull();

    $entry = AuditEntry::query()->where('action', 'members.member.verified')->sole();
    expect($entry->actor_id)->toBe($this->admin->id)
        ->and($entry->meta)->toEqual(['method' => 'list_match', 'reason' => 'surname_mismatch']);
    Event::assertDispatched(MemberVerified::class, fn (MemberVerified $event): bool => $event->memberId === $member->id);
    $this->sms->assertSentCount(1);
});

it('refuses a branch admin of another branch', function () {
    $branchAdmin = $this->orgUser($this->tree['other_branch'], ['members.approvals.manage']);
    $verification = waiting(($this->pending)($this->tree['branch']));

    expect(fn () => app(ApproveMember::class)->handle($branchAdmin, $verification))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RejectMember::class)->handle($branchAdmin, $verification, RejectReason::NotMember))->toThrow(AuthorizationException::class)
        ->and($verification->refresh()->result)->toBe(VerificationResult::Review);
});

it('lets a branch admin decide for their own branch', function () {
    $branchAdmin = $this->orgUser($this->tree['branch'], ['members.approvals.manage']);
    $verification = waiting(($this->pending)($this->tree['branch']));

    expect(app(ApproveMember::class)->handle($branchAdmin, $verification)->status)->toBe(MemberStatus::Verified);
});

it('refuses an item already decided', function () {
    $verification = waiting(($this->pending)($this->tree['branch']));
    app(RejectMember::class)->handle($this->admin, $verification, RejectReason::NotMember);

    expect(fn () => app(ApproveMember::class)->handle($this->admin, $verification->refresh()))->toThrow(LogicException::class)
        ->and(fn () => app(RejectMember::class)->handle($this->admin, $verification->refresh(), RejectReason::NotMember))->toThrow(LogicException::class);
});

it('refuses to approve a staff number a confirmed member already has', function () {
    $this->joinedMember('verified', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48121', $this->tree['union'])]);
    $verification = waiting(($this->pending)($this->tree['branch']), 'staff_no_in_use');

    try {
        app(ApproveMember::class)->handle($this->admin, $verification);
        $this->fail('Expected a refusal.');
    } catch (ProofRefused $refused) {
        expect($refused->reason)->toBe(ProofRefused::STAFF_NO_IN_USE);
    }
    expect($verification->refresh()->result)->toBe(VerificationResult::Review);
});

it('approves as retired', function () {
    $verification = waiting(($this->pending)($this->tree['branch']));

    expect(app(ApproveMember::class)->handle($this->admin, $verification, asRetired: true)->status)->toBe(MemberStatus::Retired);

    $retired = waiting(($this->pending)($this->tree['branch'], '48200'), 'retired_on_list');
    expect(app(ApproveMember::class)->handle($this->admin, $retired)->status)->toBe(MemberStatus::Retired);
});

it('rejects with each reason, audits it and sends the text', function (RejectReason $reason) {
    $member = ($this->pending)($this->tree['branch']);
    $verification = waiting($member);

    $rejected = app(RejectMember::class)->handle($this->admin, $verification, $reason, 'Not on our records');

    expect($rejected->status)->toBe(MemberStatus::Rejected)
        ->and($verification->refresh()->result)->toBe(VerificationResult::Rejected)
        ->and($verification->reason)->toBe($reason->value)
        ->and($verification->reviewer_id)->toBe($this->admin->id);
    $entry = AuditEntry::query()->where('action', 'members.member.rejected')->sole();
    expect($entry->meta)->toEqual(['reason' => $reason->value])->and($entry->actor_id)->toBe($this->admin->id);
    $this->sms->assertSentCount(1);
})->with(RejectReason::cases());

it('keeps staff numbers and masked key names out of the audit rows', function () {
    $verification = waiting(($this->pending)($this->tree['branch']));
    app(ApproveMember::class)->handle($this->admin, $verification);
    $other = waiting(($this->pending)($this->tree['branch'], '48300'));
    app(RejectMember::class)->handle($this->admin, $other, RejectReason::DetailsMismatch);

    $entries = AuditEntry::query()->where('action', 'like', 'members.member.%')->get();
    expect($entries)->toHaveCount(2);
    foreach ($entries as $entry) {
        $keys = [...array_keys($entry->before ?? []), ...array_keys($entry->after ?? []), ...array_keys($entry->meta ?? [])];
        foreach ($keys as $key) {
            expect($key)->not->toMatch('/code|tin|pin|token|secret|staff_no|ippis|setting/');
        }
        expect(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('48121')->not->toContain('48300');
    }
});

it('sends texts that fit one message with a long brand and union name', function () {
    $this->tree['union']->forceFill(['name' => str_repeat('U', 40)])->save();
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'brand.name', str_repeat('B', 12));
    $verification = waiting(($this->pending)($this->tree['branch']));
    app(ApproveMember::class)->handle($this->admin, $verification);
    $other = waiting(($this->pending)($this->tree['branch'], '48300'));
    app(RejectMember::class)->handle($this->admin, $other, RejectReason::NotMember);

    $texts = array_map(fn ($message): string => $message->text, $this->sms->sent());
    expect($texts)->toHaveCount(2);
    foreach ($texts as $text) {
        expect(mb_strlen($text))->toBeLessThanOrEqual(160)->and($text)->not->toContain('http');
    }
});
