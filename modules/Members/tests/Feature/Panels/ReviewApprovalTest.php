<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Actions\SubmitPayslip;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ListApprovals;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ReviewApproval;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    Storage::fake('local');
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();
    $this->lists = [];

    $this->listItem = function (Organisation $org, string $reason = 'surname_close', bool $retired = false): MemberVerification {
        $union = $org->union() ?? $org;
        $list = $this->lists[$union->id] ??= $this->memberList($union, [['LS-48121', 'Okafforr', 'Ada', 'Ikeja', $retired]]);
        $row = $list->rows()->firstOrFail();
        $row->forceFill(['raw' => ['staff_no' => 'LS-48121', 'surname' => 'Okafforr', 'first_name' => 'Ada', 'branch' => 'Ikeja', 'status' => $retired ? 'retired' : 'active']])->save();
        $member = $this->joinedMember('pending', $org, [
            'staff_no' => 'LS-48121',
            'staff_no_hash' => StaffNumber::hash('LS-48121', $org->union() ?? $org),
            'surname' => 'Okafor',
            'meta' => ['first_name' => 'Ada'],
        ]);
        $member->user()->firstOrFail()->forceFill(['name' => 'Ada Okafor'])->save();

        return MemberVerification::factory()->create([
            'member_id' => $member->id, 'organisation_id' => $org->id, 'result' => 'review',
            'reason' => $reason, 'member_list_row_id' => $row->id,
        ]);
    };
});

function reviewUrl(MemberVerification $verification, Organisation $tenant): string
{
    return ReviewApproval::getUrl(['record' => $verification], tenant: $tenant);
}

function reviewMember(MemberVerification $verification): Member
{
    return Member::query()->withoutGlobalScope(OrgScope::class)->findOrFail($verification->member_id);
}

it('shows what they sent next to the list row', function () {
    $item = ($this->listItem)($this->tree['branch']);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    $this->get(reviewUrl($item, $this->tree['union']))->assertOk()
        ->assertSee('Ada Okafor')
        ->assertSee('LASUTH Branch')
        ->assertSee('Staff number')
        ->assertSee('Surname spelt “Okafforr” on list')
        ->assertSee('LS-48121')
        ->assertSeeInOrder(['What they sent', 'Your list'])
        ->assertSee('Same')
        ->assertSee('Okafor')
        ->assertSee('Okafforr')
        ->assertSee('Ikeja')
        ->assertSee('data-help="members.union.approvals.review"', false);
});

it('keeps the verification record out of the page snapshot', function () {
    $item = ($this->listItem)($this->tree['branch']);
    $item->forceFill(['note' => 'Probe note 4711'])->save();
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    $this->get(reviewUrl($item, $this->tree['union']))->assertOk()
        ->assertSee('LS-48121')
        ->assertDontSee('Probe note 4711')
        ->assertDontSee('member_list_row_id')
        ->assertDontSee('evidence_media_id');
});

it('shows the payslip with a signed URL that works for 5 minutes', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_enabled', true, $this->tree['union']);
    $member = $this->joinedMember('pending', $this->tree['branch']);
    $user = $member->user()->firstOrFail();
    $user->forceFill(['name' => 'Bola Ade'])->save();
    $item = app(SubmitPayslip::class)->handle($user, new PayslipProof(
        $this->tree['union'], $this->tree['branch'], 'Bola', 'Ade', $this->payslipUpload(), true, '127.0.0.1',
    ));

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $html = (string) $this->get(reviewUrl($item, $this->tree['union']))->assertOk()
        ->assertSee('Payslip photo')
        ->assertSee('alt="Payslip photo from Bola Ade"', false)
        ->getContent();

    preg_match('/<img[^>]*src="([^"]+)"[^>]*alt="Payslip photo from/', $html, $img);
    $src = html_entity_decode($img[1] ?? '');
    expect($src)->toContain('/payslips/'.$item->ulid)->toContain('signature=');

    $this->get($src)->assertOk();
    $this->travel(6)->minutes();
    $this->get($src)->assertForbidden();
});

it('approves and rejects from the page', function () {
    $approve = ($this->listItem)($this->tree['branch']);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ReviewApproval::class, ['record' => $approve->ulid])
        ->callAction('approve', data: ['note' => 'Checked'])
        ->assertNotified()
        ->assertRedirect(ListApprovals::getUrl());
    expect(reviewMember($approve)->status)->toBe(MemberStatus::Verified)
        ->and($approve->refresh()->note)->toBe('Checked');

    $reject = ($this->listItem)($this->tree['council'], 'not_on_list');
    Livewire::test(ReviewApproval::class, ['record' => $reject->ulid])
        ->callAction('reject', data: ['reason' => 'not_on_list', 'note' => null])
        ->assertNotified()
        ->assertRedirect(ListApprovals::getUrl());
    expect(reviewMember($reject)->status)->toBe(MemberStatus::Rejected)
        ->and($reject->refresh()->reason)->toBe('not_on_list');
    $this->sms->assertSentCount(2);
});

it('approves as retired when the list says retired', function () {
    $item = ($this->listItem)($this->tree['branch'], 'retired_on_list', true);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ReviewApproval::class, ['record' => $item->ulid])
        ->assertActionVisible('approve_retired')
        ->callAction('approve_retired', data: ['note' => null]);

    expect(reviewMember($item)->status)->toBe(MemberStatus::Retired);
});

it('hides Approve as retired when the union does not allow retired access and the list does not say retired', function () {
    app(UpdateSetting::class)->handle('system', 'members.retired_access', false, $this->tree['union']);
    $item = ($this->listItem)($this->tree['branch'], 'surname_close');
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ReviewApproval::class, ['record' => $item->ulid])
        ->assertActionHidden('approve_retired')
        ->assertActionVisible('approve');
});

it('gives 404 for another union\'s verification ulid', function () {
    $theirs = ($this->listItem)($this->tree['other_branch']);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    $this->get(reviewUrl($theirs, $this->tree['union']))->assertNotFound();
});

it('does not let a branch admin open a sibling branch\'s item', function () {
    $sibling = ($this->listItem)($this->tree['council']);
    $this->asUnionAdmin($this->tree['branch'], ['members.approvals.manage']);

    $this->get(reviewUrl($sibling, $this->tree['branch']))->assertNotFound();
});

it('needs members.approvals.manage', function () {
    $item = ($this->listItem)($this->tree['branch']);
    $this->asUnionAdmin($this->tree['union']);

    $this->get(reviewUrl($item, $this->tree['union']))->assertForbidden();
});

it('keeps the full staff number off the URL', function () {
    $item = ($this->listItem)($this->tree['branch']);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    expect(reviewUrl($item, $this->tree['union']))->not->toContain('48121')
        ->and(URL::current())->not->toContain('48121');
});
