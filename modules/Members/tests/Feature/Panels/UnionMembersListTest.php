<?php

declare(strict_types=1);

use Livewire\Attributes\Url;
use Livewire\Livewire;
use Modules\Members\Models\Member;
use Modules\Members\Panels\Union\Resources\MemberResource;
use Modules\Members\Panels\Union\Resources\MemberResource\Pages\ListMembers;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function membersUrl(Organisation $tenant): string
{
    return ListMembers::getUrl(tenant: $tenant);
}

function namedMember(Tests\TestCase $test, string $status, Organisation $org, string $name, array $attributes = []): Member
{
    $member = (fn (): Member => $this->joinedMember($status, $org, $attributes))->call($test);
    $member->user()->firstOrFail()->forceFill(['name' => $name])->save();

    return $member;
}

it('needs members.members.view', function () {
    $this->asUnionAdmin($this->tree['union']);
    $this->get(membersUrl($this->tree['union']))->assertForbidden();

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(membersUrl($this->tree['union']))->assertOk()
        ->assertSee('Members')
        ->assertSee('data-help="members.union.members"', false);
});

it('lists the tenant\'s tree only: a union admin sees branches, a branch admin only theirs', function () {
    $branch = namedMember($this, 'verified', $this->tree['branch'], 'Ada Okafor', ['member_no' => 'X-LA-000101']);
    $council = namedMember($this, 'pending', $this->tree['council'], 'Bola Ade');
    $other = namedMember($this, 'verified', $this->tree['other_branch'], 'Other Union Person');

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(membersUrl($this->tree['union']))->assertOk()
        ->assertSee('Ada Okafor')
        ->assertSee('X-LA-000101')
        ->assertSee('Bola Ade')
        ->assertSee('Confirmed')
        ->assertSee('Waiting')
        ->assertDontSee('Other Union Person');

    $this->asUnionAdmin($this->tree['branch'], ['members.members.view']);
    $this->get(membersUrl($this->tree['branch']))->assertOk()
        ->assertSee('Ada Okafor')
        ->assertDontSee('Bola Ade')
        ->assertDontSee('Other Union Person');

    app(OrgContext::class)->tree($this->tree['branch']);
    Livewire::test(ListMembers::class)
        ->assertCanSeeTableRecords([$branch])
        ->assertCanNotSeeTableRecords([$council, $other]);
    // The model's scope leak test is MemberScopeTest; the resource's query adds nothing that widens it.
    expect(MemberResource::getEloquentQuery()->pluck('id')->all())->toBe([$branch->id]);
});

it('shows no staff or phone numbers', function () {
    $member = namedMember($this, 'verified', $this->tree['branch'], 'Ada Okafor', [
        'staff_no' => 'LS-48121',
        'staff_no_hash' => StaffNumber::hash('LS-48121', $this->tree['union']),
    ]);
    $phone = (string) $member->user()->firstOrFail()->phone_e164;

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(membersUrl($this->tree['union']))->assertOk()
        ->assertSee('Ada Okafor')
        ->assertDontSee('48121')
        ->assertDontSee(StaffNumber::mask('LS-48121'))
        ->assertDontSee($phone)
        ->assertDontSee(substr($phone, -7));
});

it('shows each status, the confirmed date and the next check', function () {
    namedMember($this, 'verified', $this->tree['branch'], 'Ada Okafor', ['verified_at' => '2026-11-02 10:00:00', 'recheck_due_at' => '2027-11-02 10:00:00']);
    namedMember($this, 'rejected', $this->tree['branch'], 'Bola Ade');
    namedMember($this, 'lapsed', $this->tree['branch'], 'Chidi Eze');
    namedMember($this, 'retired', $this->tree['branch'], 'Dayo Bello');

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(membersUrl($this->tree['union']))->assertOk()
        ->assertSee('Not confirmed')
        ->assertSee('Lapsed')
        ->assertSee('Retired')
        ->assertSee('2 Nov 2026')
        ->assertSee('2 Nov 2027')
        ->assertSee('Next check');
});

it('filters by status and branch and searches by name', function () {
    $ours = namedMember($this, 'verified', $this->tree['branch'], 'Ada Okafor');
    $council = namedMember($this, 'pending', $this->tree['council'], 'Bola Ade');

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    app(OrgContext::class)->tree($this->tree['union']);

    Livewire::test(ListMembers::class)
        ->filterTable('branch', $this->tree['branch']->id)
        ->assertCanSeeTableRecords([$ours])
        ->assertCanNotSeeTableRecords([$council]);

    Livewire::test(ListMembers::class)
        ->filterTable('status', 'pending')
        ->assertCanSeeTableRecords([$council])
        ->assertCanNotSeeTableRecords([$ours]);

    Livewire::test(ListMembers::class)
        ->searchTable('bola')
        ->assertCanSeeTableRecords([$council])
        ->assertCanNotSeeTableRecords([$ours]);
});

it('keeps the search text out of the address bar', function () {
    expect((new ReflectionProperty(ListMembers::class, 'tableSearch'))->getAttributes(Url::class))->toBe([]);
});

it('cannot create, edit or delete members', function () {
    $member = $this->joinedMember('verified', $this->tree['branch']);
    $this->asUnionAdmin($this->tree['union'], ['members.members.view', 'members.approvals.manage', 'members.lists.manage']);
    app(OrgContext::class)->tree($this->tree['union']);

    expect(MemberResource::canCreate())->toBeFalse()
        ->and(MemberResource::canEdit($member))->toBeFalse()
        ->and(MemberResource::canDelete($member))->toBeFalse()
        ->and(array_keys(MemberResource::getPages()))->toBe(['index']);
});

it('shows 25 members in fewer than 12 queries', function () {
    foreach (range(1, 25) as $i) {
        $this->joinedMember($i % 3 === 0 ? 'pending' : 'verified', $i % 2 === 0 ? $this->tree['branch'] : $this->tree['council']);
    }

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    app(OrgContext::class)->tree($this->tree['union']);
    Livewire::test(ListMembers::class);

    $this->assertQueryCountBelow(12, function () {
        Livewire::test(ListMembers::class)->assertCountTableRecords(25);
    });
});
