<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\RecheckMember;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC'));
    $this->confirmed = fn (Organisation $branch, string $staffNo = '48121', array $attributes = []): Member => $this->joinedMember('verified', $branch, [
        'staff_no' => $staffNo,
        'staff_no_hash' => StaffNumber::hash($staffNo, $branch->union() ?? $branch),
        'surname' => 'Okafor',
        'recheck_due_at' => now()->subDay(),
        ...$attributes,
    ]);
});

it('approves a member still on the list, moves the next check on and sends no text', function () {
    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $member = ($this->confirmed)($this->tree['branch']);

    $verification = app(RecheckMember::class)->handle($member, 'due');

    $member->refresh();
    expect($verification->method)->toBe(VerificationMethod::Recheck)
        ->and($verification->result)->toBe(VerificationResult::Approved)
        ->and($verification->reason)->toBe('matched')
        ->and($verification->decided_at)->not->toBeNull()
        ->and($member->status)->toBe(MemberStatus::Verified)
        ->and($member->verified_method)->toBe(VerificationMethod::Recheck)
        ->and($member->recheck_due_at?->equalTo(now()->addMonths(12)))->toBeTrue();
    $this->sms->assertSentCount(0);

    $entry = AuditEntry::query()->where('action', 'members.member.verified')->sole();
    expect($entry->actor_label)->toBe('system')->and($entry->actor_id)->toBeNull()
        ->and($entry->meta)->toEqual(['method' => 'recheck', 'reason' => 'matched']);
});

it('opens a review when the member is not on the new list, texts them and keeps them confirmed', function () {
    $this->memberList($this->tree['union'], [['48999', 'Bello']]);
    $member = ($this->confirmed)($this->tree['branch']);

    $verification = app(RecheckMember::class)->handle($member, 'list');

    expect($verification->result)->toBe(VerificationResult::Review)
        ->and($verification->method)->toBe(VerificationMethod::Recheck)
        ->and($verification->reason)->toBe('not_on_new_list')
        ->and($member->refresh()->status)->toBe(MemberStatus::Verified);
    $this->sms->assertSentCount(1);
    $text = $this->sms->sent()[0]->text;
    expect($text)->toContain('Medical and Health Workers Union is checking your membership again. Your card still works.')
        ->not->toContain('http')->and(mb_strlen($text))->toBeLessThanOrEqual(160);
});

it('keeps the matcher reason for a mismatch on a yearly check', function () {
    $this->memberList($this->tree['union'], [['48121', 'Adeyemi']]);
    $member = ($this->confirmed)($this->tree['branch']);

    expect(app(RecheckMember::class)->handle($member, 'due')->reason)->toBe('surname_mismatch');
});

it('opens a yearly check review for a payslip member and for a member with no list', function () {
    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $payslip = ($this->confirmed)($this->tree['branch'], '48121', ['verified_method' => 'payslip']);
    $noList = ($this->confirmed)($this->tree['other_branch'], '48122');

    expect(app(RecheckMember::class)->handle($payslip, 'due')->reason)->toBe('recheck_due')
        ->and(app(RecheckMember::class)->handle($noList, 'due')->reason)->toBe('recheck_due');
    $this->sms->assertSentCount(2);
});

it('turns a verified member retired when the list row says retired', function () {
    $this->memberList($this->tree['union'], [['48121', 'Okafor', null, null, true]]);
    $member = ($this->confirmed)($this->tree['branch']);

    $verification = app(RecheckMember::class)->handle($member, 'list');

    expect($verification->result)->toBe(VerificationResult::Approved)
        ->and($verification->reason)->toBe('retired_on_list')
        ->and($member->refresh()->status)->toBe(MemberStatus::Retired);
});

it('keeps a retired member retired when the list still has them', function () {
    $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $member = ($this->confirmed)($this->tree['branch'], '48121', ['status' => 'retired']);

    app(RecheckMember::class)->handle($member, 'due');

    expect($member->refresh()->status)->toBe(MemberStatus::Retired);
});

it('does not open a second review while one is open', function () {
    $member = ($this->confirmed)($this->tree['branch']);

    $first = app(RecheckMember::class)->handle($member, 'due');
    $second = app(RecheckMember::class)->handle($member->refresh(), 'list');

    expect($second->id)->toBe($first->id)
        ->and(MemberVerification::query()->withoutGlobalScopes()->where('member_id', $member->id)->count())->toBe(1);
    $this->sms->assertSentCount(1);
});

it('refuses a member who is not confirmed', function () {
    $member = $this->joinedMember('pending', $this->tree['branch']);

    app(RecheckMember::class)->handle($member, 'due');
})->throws(LogicException::class);

it('tells the member on the Card tab while the check is open', function () {
    $member = ($this->confirmed)($this->tree['branch']);
    $this->asMember($member->user()->firstOrFail());
    $this->get('/app/card')->assertOk()->assertDontSee('Your union is checking your membership again.');

    app(RecheckMember::class)->handle($member, 'due');

    $this->get('/app/card')->assertOk()
        ->assertSee('Your union is checking your membership again. Your card still works.')
        ->assertSee('class="mcard"', false);
});
