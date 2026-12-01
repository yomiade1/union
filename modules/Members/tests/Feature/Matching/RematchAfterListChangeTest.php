<?php

declare(strict_types=1);

use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Jobs\RematchAfterListChange;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->fakeSms();
});

it('approves a person waiting with not on list when the new list has them, and leaves a mismatch alone', function () {
    $this->memberList($this->tree['union'], [['48122', 'Bello']]);
    $notOnList = app(SubmitStaffNumber::class)->handle($this->member(), new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));
    $mismatch = app(SubmitStaffNumber::class)->handle($this->member(['phone_e164' => '+2348034127757']), new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48122', 'Ada', 'Okafor'));
    $noList = app(SubmitStaffNumber::class)->handle($this->member(['phone_e164' => '+2348034127758']), new StaffNumberProof($this->tree['other_union'], $this->tree['other_branch'], '48121', 'Ada', 'Okafor'));
    expect($notOnList->reason)->toBe(MatchReason::NotOnList->value)
        ->and($mismatch->reason)->toBe(MatchReason::SurnameMismatch->value)
        ->and($noList->reason)->toBe(MatchReason::NoList->value);

    $new = $this->memberList($this->tree['council'], [['48121', 'Okafor'], ['48122', 'Okafor']]);
    app()->call([new RematchAfterListChange($new->id), 'handle']);

    $members = Member::query()->withoutGlobalScope(OrgScope::class)->get()->keyBy('id');
    expect($notOnList->refresh()->result)->toBe(VerificationResult::Approved)
        ->and($notOnList->member_list_row_id)->not->toBeNull()
        ->and($notOnList->reason)->toBe(MatchReason::Matched->value)
        ->and($members[$notOnList->member_id]->status)->toBe(MemberStatus::Verified)
        ->and($mismatch->refresh()->result)->toBe(VerificationResult::Review)
        ->and($members[$mismatch->member_id]->status)->toBe(MemberStatus::Pending)
        // Outside the list's tree: not re-run.
        ->and($noList->refresh()->result)->toBe(VerificationResult::Review);

    // Counted after the re-match.
    expect($new->refresh()->matched)->toBe(1)->and($new->unmatched)->toBe(1);
});

it('runs when dispatched for an active list', function () {
    $waiting = app(SubmitStaffNumber::class)->handle($this->member(), new StaffNumberProof($this->tree['union'], $this->tree['branch'], '48121', 'Ada', 'Okafor'));
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']]);

    RematchAfterListChange::dispatch($list->id);

    expect($waiting->refresh()->result)->toBe(VerificationResult::Approved);
});
