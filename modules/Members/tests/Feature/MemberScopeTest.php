<?php

declare(strict_types=1);

use Modules\Members\Models\Member;
use Modules\Orgs\Models\Organisation;

it('keeps members inside their organisation tree', function () {
    $this->assertCannotSeeAcrossScope(Member::class, fn (Organisation $org) => $this->joinedMember('pending', $org));
});

it('lets a person view their own member row', function () {
    $member = $this->joinedMember('pending', $this->organisationTree()['branch']);
    $user = $member->user()->firstOrFail();

    expect($user->can('view', $member))->toBeTrue()
        ->and($this->member(['phone_e164' => '+2348034127757'])->can('view', $member))->toBeFalse();
});

it('lets a union admin with members.members.view see members of branches below, not another union', function () {
    $tree = $this->organisationTree();
    $member = $this->joinedMember('pending', $tree['branch']);
    $elsewhere = $this->joinedMember('pending', $tree['other_branch']);

    $admin = $this->orgUser($tree['union'], ['members.members.view']);
    $noPermission = $this->orgUser($tree['union'], ['orgs.dashboard.view']);
    $branchAdmin = $this->orgUser($tree['other_branch'], ['members.members.view']);

    expect($admin->can('view', $member))->toBeTrue()
        ->and($admin->can('view', $elsewhere))->toBeFalse()
        ->and($noPermission->can('view', $member))->toBeFalse()
        ->and($branchAdmin->can('view', $member))->toBeFalse()
        ->and($branchAdmin->can('view', $elsewhere))->toBeTrue();
});
