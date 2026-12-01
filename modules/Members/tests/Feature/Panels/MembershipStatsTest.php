<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\RejectMember;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Widgets\MembershipStats;
use Modules\Members\Support\MembershipCounts;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Union\Pages\Dashboard;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function openItem(Tests\TestCase $test, Organisation $org): MemberVerification
{
    $member = (fn () => $this->joinedMember('pending', $org))->call($test);

    return MemberVerification::factory()->create(['member_id' => $member->id, 'organisation_id' => $org->id, 'result' => 'review']);
}

it('counts per status in the tree only', function () {
    $this->travelTo(now('Africa/Lagos')->setDate(2026, 11, 20)->setTime(12, 0));

    $this->joinedMember('verified', $this->tree['branch']);
    $this->joinedMember('retired', $this->tree['council']);
    $this->joinedMember('verified', $this->tree['branch'], ['verified_method' => 'payslip', 'verified_at' => now()->subMonths(2)]);
    $this->joinedMember('verified', $this->tree['branch'], ['verified_by_user_id' => $this->orgUser($this->tree['union'], [])->id]);
    $this->joinedMember('rejected', $this->tree['branch']);
    $this->joinedMember('lapsed', $this->tree['branch']);
    openItem($this, $this->tree['branch']);
    openItem($this, $this->tree['council']);
    $this->joinedMember('verified', $this->tree['other_branch']);
    openItem($this, $this->tree['other_branch']);

    $union = app(MembershipCounts::class)->for($this->tree['union']);
    expect($union)->toBe(['confirmed' => 4, 'waiting' => 2, 'matched' => 2, 'joined_this_month' => 3]);

    expect(app(MembershipCounts::class)->for($this->tree['branch']))
        ->toBe(['confirmed' => 3, 'waiting' => 1, 'matched' => 1, 'joined_this_month' => 2]);
});

it('caches the figures and forgets them on a decision for the member\'s tree', function () {
    $approve = openItem($this, $this->tree['branch']);
    $reject = openItem($this, $this->tree['branch']);
    $counts = app(MembershipCounts::class);

    expect($counts->for($this->tree['union'])['waiting'])->toBe(2)
        ->and(Cache::has('members:counts:'.$this->tree['union']->id))->toBeTrue();

    openItem($this, $this->tree['branch']);
    expect($counts->for($this->tree['union'])['waiting'])->toBe(2);

    app(ApproveMember::class)->handle('system', $approve);
    expect(Cache::has('members:counts:'.$this->tree['union']->id))->toBeFalse()
        ->and($counts->for($this->tree['union']))->toMatchArray(['confirmed' => 1, 'waiting' => 2])
        ->and($counts->for($this->tree['branch'])['confirmed'])->toBe(1);

    app(RejectMember::class)->handle('system', $reject, RejectReason::NotMember);
    expect($counts->for($this->tree['union'])['waiting'])->toBe(1)
        ->and($counts->for($this->tree['council'])['waiting'])->toBe(1);
});

it('shows the figures on the dashboard, linking waiting to Approvals for a person who decides', function () {
    $this->joinedMember('verified', $this->tree['branch']);
    openItem($this, $this->tree['branch']);

    $this->asUnionAdmin($this->tree['union'], ['members.members.view', 'members.approvals.manage']);
    $this->get(Dashboard::getUrl(tenant: $this->tree['union']))->assertOk()
        ->assertSee('Confirmed members')
        ->assertSee('Waiting for you')
        ->assertSee('Joined this month')
        ->assertSee('Matched your list on their own')
        ->assertSee('Open Approvals')
        ->assertDontSee('Your dashboard fills up as members join.');

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    Livewire::test(MembershipStats::class)
        ->assertSee('Waiting for you')
        ->assertDontSee('Open Approvals');
});

it('hides the widget without members.members.view and shows the empty state instead', function () {
    $this->joinedMember('verified', $this->tree['branch']);

    $this->asUnionAdmin($this->tree['union']);
    expect(MembershipStats::canView())->toBeFalse();
    $this->get(Dashboard::getUrl(tenant: $this->tree['union']))->assertOk()
        ->assertDontSee('Confirmed members')
        ->assertSee('Your dashboard fills up as members join.');
});

it('keeps the empty state until the first member is confirmed', function () {
    openItem($this, $this->tree['branch']);

    $this->asUnionAdmin($this->tree['union'], ['members.members.view']);
    $this->get(Dashboard::getUrl(tenant: $this->tree['union']))->assertOk()
        ->assertSee('Confirmed members')
        ->assertSee('Your dashboard fills up as members join.');
});
