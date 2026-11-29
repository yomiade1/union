<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Jobs\RematchAfterListChange;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->confirmed = fn (Organisation $branch, string $staffNo, string $method = 'list_match'): Member => $this->joinedMember('verified', $branch, [
        'staff_no' => $staffNo,
        'staff_no_hash' => StaffNumber::hash($staffNo, $branch->union() ?? $branch),
        'surname' => 'Okafor',
        'verified_method' => $method,
        'recheck_due_at' => now()->addMonths(6),
    ]);
});

function recheckOf(Member $member): ?MemberVerification
{
    return MemberVerification::query()->withoutGlobalScopes()
        ->where('member_id', $member->id)->where('method', VerificationMethod::Recheck)->first();
}

it('re-checks list-matched members of the list tree when a list comes into use', function () {
    $onList = ($this->confirmed)($this->tree['branch'], '48121');
    $rechecked = ($this->confirmed)($this->tree['branch'], '48122', 'recheck');
    $gone = ($this->confirmed)($this->tree['branch'], '48123');
    $elsewhere = ($this->confirmed)($this->tree['other_branch'], '48124');

    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor'], ['48122', 'Okafor']]);
    app()->call([new RematchAfterListChange($list->id), 'handle']);

    expect(recheckOf($onList)?->result)->toBe(VerificationResult::Approved)
        ->and(recheckOf($rechecked)?->result)->toBe(VerificationResult::Approved)
        ->and(recheckOf($gone)?->result)->toBe(VerificationResult::Review)
        ->and(recheckOf($gone)?->reason)->toBe('not_on_new_list')
        ->and($gone->refresh()->status)->toBe(MemberStatus::Verified)
        ->and(recheckOf($elsewhere))->toBeNull();
    $this->sms->assertSentCount(1);

    // Counted after the re-check.
    expect($list->refresh()->matched)->toBe(2);
});

it('does nothing when re-checks on upload are off at the union', function () {
    app(UpdateSetting::class)->handle('system', 'members.recheck_on_list_upload', false, $this->tree['union']);
    $gone = ($this->confirmed)($this->tree['branch'], '48123');

    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    app()->call([new RematchAfterListChange($list->id), 'handle']);

    expect(recheckOf($gone))->toBeNull();
    $this->sms->assertSentCount(0);
});

it('does not re-check payslip members on a list upload', function () {
    $payslip = ($this->confirmed)($this->tree['branch'], '48123', 'payslip');

    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    app()->call([new RematchAfterListChange($list->id), 'handle']);

    expect(recheckOf($payslip))->toBeNull();
});
