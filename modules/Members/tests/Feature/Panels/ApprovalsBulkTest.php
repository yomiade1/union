<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\DecideMany;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ListApprovals;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->sms = $this->fakeSms();

    $this->item = function (Organisation $org, int $n): MemberVerification {
        $member = $this->joinedMember('pending', $org, [
            'staff_no' => 'LS-'.$n,
            'staff_no_hash' => StaffNumber::hash('LS-'.$n, $org->union() ?? $org),
            'surname' => 'Okafor',
        ]);

        return MemberVerification::factory()->create([
            'member_id' => $member->id, 'organisation_id' => $org->id, 'result' => 'review', 'reason' => 'not_on_list',
        ]);
    };
});

function bulkMember(MemberVerification $verification): Member
{
    return Member::query()->withoutGlobalScope(OrgScope::class)->findOrFail($verification->member_id);
}

it('approves 3 selected: verified, texted and audited', function () {
    $items = collect(range(1, 3))->map(fn (int $n) => ($this->item)($this->tree['branch'], $n));
    $admin = $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('approve', $items->all())
        ->assertNotified('3 members approved. We have sent each of them a text.');

    foreach ($items as $item) {
        expect(bulkMember($item)->status)->toBe(MemberStatus::Verified)
            ->and($item->refresh()->reviewer_id)->toBe($admin->id);
    }
    $this->sms->assertSentCount(3);
    expect(AuditEntry::query()->where('action', 'members.member.verified')->where('actor_id', $admin->id)->count())->toBe(3);
});

it('rejects 2 with a reason and a note: texted and audited', function () {
    $items = collect(range(1, 2))->map(fn (int $n) => ($this->item)($this->tree['branch'], $n));
    $admin = $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('reject', $items->all(), data: ['reason' => 'details_mismatch', 'note' => 'Come to the branch office'])
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified('2 people rejected. We have sent each of them a text.');

    foreach ($items as $item) {
        $item->refresh();
        expect(bulkMember($item)->status)->toBe(MemberStatus::Rejected)
            ->and($item->result)->toBe(VerificationResult::Rejected)
            ->and($item->reason)->toBe('details_mismatch')
            ->and($item->note)->toBe('Come to the branch office');
    }
    $this->sms->assertSentCount(2);
    expect(AuditEntry::query()->where('action', 'members.member.rejected')->where('actor_id', $admin->id)->count())->toBe(2);
});

it('needs a reason to reject, from the four union reasons', function () {
    $item = ($this->item)($this->tree['branch'], 1);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('reject', [$item], data: ['reason' => null])
        ->assertHasTableBulkActionErrors(['reason' => 'required']);
    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('reject', [$item], data: ['reason' => 'no_match'])
        ->assertHasTableBulkActionErrors(['reason']);

    expect($item->refresh()->isOpen())->toBeTrue();
});

it('skips a row decided meanwhile and counts it', function () {
    $items = collect(range(1, 3))->map(fn (int $n) => ($this->item)($this->tree['branch'], $n));
    $admin = $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);

    // Someone else decided the first one after the page loaded.
    $items[0]->forceFill(['result' => 'withdrawn', 'decided_at' => now()])->save();

    $result = app(DecideMany::class)->approve($admin, $items);
    expect($result)->toBe(['done' => 2, 'skipped' => 1]);
    $this->sms->assertSentCount(2);
});

it('says how many could not be changed (a staff number already used by a confirmed member)', function () {
    $items = collect(range(1, 2))->map(fn (int $n) => ($this->item)($this->tree['branch'], $n));
    $this->joinedMember('verified', $this->tree['branch'], [
        'staff_no' => 'LS-1',
        'staff_no_hash' => StaffNumber::hash('LS-1', $this->tree['union']),
    ]);
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('approve', $items->all())
        ->assertNotified('1 could not be changed. Open them to see why.');

    expect($items[0]->refresh()->isOpen())->toBeTrue()
        ->and(bulkMember($items[1])->status)->toBe(MemberStatus::Verified);
});

it('refuses more than 100 at once', function () {
    $admin = $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    $many = new Collection(array_fill(0, 101, new MemberVerification));

    expect(fn () => app(DecideMany::class)->approve($admin, $many))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(DecideMany::class)->reject($admin, $many, RejectReason::NotMember, null))->toThrow(InvalidArgumentException::class);
    $this->sms->assertNothingSent();
});

it('shows the too-many message in the table', function () {
    $items = collect(range(1, 101))->map(fn (int $n) => ($this->item)($this->tree['branch'], $n));
    $this->asUnionAdmin($this->tree['union'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListApprovals::class)
        ->callTableBulkAction('approve', $items->all())
        ->assertNotified('Choose 100 people or fewer at a time.');
    $this->sms->assertNothingSent();
});

it('ignores rows outside a branch admin\'s branch', function () {
    $mine = ($this->item)($this->tree['branch'], 1);
    $sibling = ($this->item)($this->tree['council'], 2);
    $admin = $this->asUnionAdmin($this->tree['branch'], ['members.approvals.manage']);
    app(OrgContext::class)->tree($this->tree['branch']);

    Livewire::test(ListApprovals::class)
        ->assertCanNotSeeTableRecords([$sibling])
        ->callTableBulkAction('approve', [$mine, $sibling]);

    expect(bulkMember($mine)->status)->toBe(MemberStatus::Verified)
        ->and(bulkMember($sibling)->status)->toBe(MemberStatus::Pending)
        ->and($sibling->refresh()->isOpen())->toBeTrue();

    // Called directly with a row outside their branch: refused for that row, counted as skipped.
    app(OrgContext::class)->none();
    expect(app(DecideMany::class)->approve($admin, collect([$sibling])))->toBe(['done' => 0, 'skipped' => 1]);
});
