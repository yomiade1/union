<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\DecideTask;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

function waitingRow(Partner $partner, string $key): PartnerRequirement
{
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
    $row->forceFill(['status' => RequirementStatus::Submitted, 'fallback' => true])->save();

    return $row;
}

it('passes a fallback upload', function () {
    $partner = $this->submittedPartner();
    $row = waitingRow($partner, 'cac');
    $reviewer = $this->asReviewer();

    app(DecideTask::class)->handle($reviewer, $row, true, null);

    expect($row->refresh()->status)->toBe(RequirementStatus::Passed)
        ->and($row->completed_by_user_id)->toBe($reviewer->id);
    $entry = AuditEntry::query()->where('action', 'partners.requirement.status_changed')->latest('id')->first();
    expect($entry->meta)->toMatchArray(['requirement' => 'cac', 'old' => 'submitted', 'new' => 'passed']);
});

it('fails a task with a note the partner sees on its checklist', function () {
    $partner = $this->submittedPartner();
    $row = waitingRow($partner, 'cac');
    $reviewer = $this->asReviewer();

    expect(fn () => app(DecideTask::class)->handle($reviewer, $row, false, ''))->toThrow(ValidationException::class);
    app(DecideTask::class)->handle($reviewer, $row, false, 'The certificate is cut off at the bottom.');

    expect($row->refresh()->status)->toBe(RequirementStatus::Failed)
        ->and(Checklist::for($partner)->find('cac')->note)->toBe('The certificate is cut off at the bottom.');
});

it('verifies or fails a bank account waiting for review', function (bool $ok, BankAccountStatus $expected, RequirementStatus $task) {
    $this->requirementSet([['key' => 'bank_account', 'group' => 'paid', 'type' => 'bank_account', 'rules' => []]], priority: 300);
    $partner = $this->submittedPartner();
    $account = new BankAccount;
    $account->forceFill([
        'owner_type' => $partner->getMorphClass(), 'owner_id' => $partner->id, 'bank_name' => 'Access Bank', 'bank_code' => '044',
        'account_no' => '0123456789', 'account_no_hash' => str_repeat('b', 64), 'account_no_last4' => '6789', 'status' => BankAccountStatus::Review,
    ])->save();
    $row = waitingRow($partner, 'bank_account');
    $reviewer = $this->asReviewer();

    app(DecideTask::class)->handle($reviewer, $row, $ok, $ok ? null : 'The letter is for another account.');

    expect($account->refresh()->status)->toBe($expected)
        ->and($account->verified_at !== null)->toBe($ok)
        ->and($row->refresh()->status)->toBe($task);
})->with([
    'verified' => [true, BankAccountStatus::Verified, RequirementStatus::Passed],
    'failed' => [false, BankAccountStatus::Failed, RequirementStatus::Failed],
]);

it('refuses a task that is not waiting for review', function () {
    $partner = $this->submittedPartner();
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->sole();
    $reviewer = $this->asReviewer();

    expect(fn () => app(DecideTask::class)->handle($reviewer, $row, true, null))->toThrow(LogicException::class);
});
