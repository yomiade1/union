<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ListApprovals;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

/**
 * An open review item for a new pending member of $org, sent $hoursAgo hours ago.
 */
function approvalItem(Tests\TestCase $test, Organisation $org, string $reason = 'not_on_list', array $member = [], string $method = 'list_match', int $hoursAgo = 1, ?int $rowId = null): MemberVerification
{
    $staffNo = $member['staff_no'] ?? null;
    $made = (fn (): Member => $this->joinedMember('pending', $org, [
        'staff_no' => $staffNo,
        'staff_no_hash' => $staffNo === null ? null : StaffNumber::hash($staffNo, $org->union() ?? $org),
        'surname' => 'Okafor',
    ]))->call($test);
    if (isset($member['name'])) {
        $made->user()->firstOrFail()->forceFill(['name' => $member['name']])->save();
    }

    $verification = MemberVerification::factory()->create([
        'member_id' => $made->id,
        'organisation_id' => $org->id,
        'method' => $method,
        'result' => 'review',
        'reason' => $reason,
        'member_list_row_id' => $rowId,
    ]);
    $verification->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();

    return $verification;
}

function approvalsUrl(Organisation $tenant): string
{
    return ListApprovals::getUrl(tenant: $tenant);
}

it('needs members.approvals.manage', function () {
    $this->asUnionAdmin($this->tree['union']);
    $this->get(approvalsUrl($this->tree['union']))->assertForbidden();

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))->assertOk()
        ->assertSee('Approvals')
        ->assertSee('data-help="members.union.approvals"', false);
});

it('lists open items in the tenant\'s tree only, oldest first', function () {
    $newer = approvalItem($this, $this->tree['branch'], member: ['name' => 'Newer Person'], hoursAgo: 1);
    $older = approvalItem($this, $this->tree['branch'], member: ['name' => 'Older Person'], hoursAgo: 30);
    $other = approvalItem($this, $this->tree['other_branch'], member: ['name' => 'Other Union Person']);
    $decided = approvalItem($this, $this->tree['branch'], member: ['name' => 'Decided Person']);
    $decided->forceFill(['result' => 'approved', 'decided_at' => now()])->save();

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))->assertOk()
        ->assertSeeInOrder(['Older Person', 'Newer Person'])
        ->assertDontSee('Other Union Person')
        ->assertDontSee('Decided Person')
        ->assertSee('2 people are waiting.');

    app(OrgContext::class)->tree($this->tree['union']);
    Livewire::test(ListApprovals::class)
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
        ->assertCanNotSeeTableRecords([$other, $decided]);
});

it('shows masked staff numbers only', function () {
    approvalItem($this, $this->tree['branch'], member: ['staff_no' => 'LS-48121', 'name' => 'Ada Okafor']);
    approvalItem($this, $this->tree['branch'], 'payslip', member: ['name' => 'Bola Ade'], method: 'payslip');

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))->assertOk()
        ->assertSee(StaffNumber::mask('LS-48121'))
        ->assertDontSee('LS-48121')
        ->assertDontSee('48121')
        ->assertSee('Staff number')
        ->assertSee('Payslip photo')
        ->assertSee('LASUTH Branch');
});

it('shows a badge for why each item needs a person', function () {
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafforr']]);
    $row = $list->rows()->firstOrFail();
    $row->forceFill(['raw' => ['staff_no' => '48121', 'surname' => 'Okafforr', 'branch' => 'Ikeja']])->save();

    approvalItem($this, $this->tree['branch'], 'surname_close', rowId: $row->id);
    approvalItem($this, $this->tree['branch'], 'branch_mismatch', rowId: $row->id);
    approvalItem($this, $this->tree['branch'], 'not_on_list');
    approvalItem($this, $this->tree['branch'], 'payslip', method: 'payslip');
    approvalItem($this, $this->tree['branch'], 'retired_on_list', rowId: $row->id);

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))->assertOk()
        ->assertSee('Surname spelt “Okafforr” on list')
        ->assertSee('Branch on list: Ikeja')
        ->assertSee('Number not on list')
        ->assertSee('Photo to check')
        ->assertSee('Retired on list')
        ->assertDontSee('48121');
});

it('filters by branch and searches by name', function () {
    $ours = approvalItem($this, $this->tree['branch'], member: ['name' => 'Ada Okafor']);
    $council = approvalItem($this, $this->tree['council'], member: ['name' => 'Bola Ade']);

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->filterTable('branch', $this->tree['branch']->id)
        ->assertCanSeeTableRecords([$ours])
        ->assertCanNotSeeTableRecords([$council]);

    Livewire::test(ListApprovals::class)
        ->searchTable('bola')
        ->assertCanSeeTableRecords([$council])
        ->assertCanNotSeeTableRecords([$ours]);

    Livewire::test(ListApprovals::class)
        ->filterTable('reason', 'not_on_list')
        ->assertCanSeeTableRecords([$ours, $council]);
});

it('keeps the search text out of the address bar', function () {
    expect((new ReflectionProperty(ListApprovals::class, 'tableSearch'))->getAttributes(Livewire\Attributes\Url::class))->toBe([]);
});

it('counts open items in the navigation badge', function () {
    approvalItem($this, $this->tree['branch']);
    approvalItem($this, $this->tree['council']);
    approvalItem($this, $this->tree['other_branch']);

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    expect(ApprovalResource::getNavigationBadge())->toBe('2');
    $this->get(approvalsUrl($this->tree['union']))->assertSee('Approvals');
});

it('says how many matched the list and joined on their own while a list is active', function () {
    approvalItem($this, $this->tree['branch']);
    $this->joinedMember('verified', $this->tree['branch']);
    $this->joinedMember('verified', $this->tree['branch']);
    $this->joinedMember('verified', $this->tree['branch'], ['verified_method' => 'payslip']);

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))
        ->assertSee('1 person is waiting.')
        ->assertDontSee('matched your list');

    $this->memberList($this->tree['union'], [['1', 'Okafor']]);
    $this->get(approvalsUrl($this->tree['union']))
        ->assertSee('2 matched your list and joined on their own.')
        ->assertSee('Only you and other admins of your union can see these details. Payslip photos are deleted 30 days after you decide.');
});

it('counts only people confirmed by the list with no person deciding, as the dashboard does', function () {
    $admin = $this->orgUser($this->tree['union'], ['members.approvals.manage']);
    $this->joinedMember('verified', $this->tree['branch']);
    $this->joinedMember('retired', $this->tree['branch']);
    // Approved by an admin from the queue: not "on their own".
    $this->joinedMember('verified', $this->tree['branch'], ['verified_by_user_id' => $admin->id]);
    $this->joinedMember('verified', $this->tree['branch'], ['verified_by_user_id' => $admin->id]);
    $this->memberList($this->tree['union'], [['1', 'Okafor']]);

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $this->get(approvalsUrl($this->tree['union']))->assertSee('2 matched your list and joined on their own.');
    expect(app(Modules\Members\Support\MembershipCounts::class)->for($this->tree['union'])['matched'])->toBe(2);
});

it('shows 25 items in fewer than 15 queries', function () {
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $row = $list->rows()->firstOrFail();
    foreach (range(1, 25) as $i) {
        approvalItem($this, $this->tree['branch'], $i % 2 === 0 ? 'surname_close' : 'not_on_list', member: ['staff_no' => 'LS-'.(48000 + $i)], rowId: $i % 2 === 0 ? $row->id : null);
    }

    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);
    Livewire::test(ListApprovals::class);

    $this->assertQueryCountBelow(15, function () {
        Livewire::test(ListApprovals::class)->assertCountTableRecords(25);
    });
});
