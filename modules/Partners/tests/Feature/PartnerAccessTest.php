<?php

declare(strict_types=1);

use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerAccess;

const PARTNER_PERMISSIONS = [
    'partners.portal.access', 'partners.business.manage', 'partners.brands.manage', 'partners.locations.manage',
    'partners.agreements.sign', 'partners.bank.manage', 'partners.team.manage',
];

it('allows a Partner owner every partner permission', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);

    foreach (PARTNER_PERMISSIONS as $permission) {
        expect(PartnerAccess::allows($owner, $permission, $partner))->toBeTrue($permission);
    }
    expect(PartnerAccess::canEnter($owner, $partner))->toBeTrue()
        ->and(PartnerAccess::roleOf($owner, $partner)?->name)->toBe('Partner owner')
        ->and(PartnerAccess::partnersFor($owner)->pluck('id')->all())->toBe([$partner->id]);
});

it('allows a Cashier only into the portal', function () {
    $partner = $this->partner();
    $cashier = $this->partnerUser($partner, 'Cashier');

    expect(PartnerAccess::allows($cashier, 'partners.portal.access', $partner))->toBeTrue();
    foreach (array_diff(PARTNER_PERMISSIONS, ['partners.portal.access']) as $permission) {
        expect(PartnerAccess::allows($cashier, $permission, $partner))->toBeFalse($permission);
    }
});

it('denies a person whose row was removed', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    PartnerUser::query()->where('user_id', $owner->id)->update(['status' => PartnerUserStatus::Removed->value]);
    PartnerAccess::forget($owner);

    expect(PartnerAccess::allows($owner, 'partners.portal.access', $partner))->toBeFalse()
        ->and(PartnerAccess::roleOf($owner, $partner))->toBeNull()
        ->and(PartnerAccess::partnersFor($owner))->toBeEmpty();
});

it('denies at another partner', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $owner = $this->partnerUser($partner);

    expect(PartnerAccess::allows($owner, 'partners.portal.access', $other))->toBeFalse()
        ->and(PartnerAccess::canEnter($owner, $other))->toBeFalse();
});

it('denies at an offboarded or deleted partner', function () {
    $offboarded = $this->partner([], 'offboarded');
    $deleted = $this->partner(['trading_name' => 'Gone Pharmacy']);
    $one = $this->partnerUser($offboarded);
    $two = $this->partnerUser($deleted);
    $deleted->delete();

    expect(PartnerAccess::allows($one, 'partners.portal.access', $offboarded))->toBeFalse()
        ->and(PartnerAccess::allows($two, 'partners.portal.access', $deleted))->toBeFalse()
        ->and(PartnerAccess::partnersFor($one))->toBeEmpty()
        ->and(PartnerAccess::partnersFor($two))->toBeEmpty();
});

it('denies staff, even with every platform permission', function () {
    $partner = $this->partner();
    $staff = $this->staff(PARTNER_PERMISSIONS);
    $staff->givePermissionTo(['partners.partners.manage', 'partners.partners.view']);

    foreach (PARTNER_PERMISSIONS as $permission) {
        expect(PartnerAccess::allows($staff, $permission, $partner))->toBeFalse($permission);
    }
    expect(PartnerAccess::partnersFor($staff))->toBeEmpty();
});

it('denies member and union accounts, even with a partner row', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    $member = $this->member();
    $union = $this->orgUser($this->organisationTree()['union'], ['orgs.portal.access']);
    foreach ([$member, $union] as $person) {
        (new PartnerUser)->forceFill([
            'partner_id' => $partner->id, 'user_id' => $person->id, 'role_id' => PartnerAccess::roleOf($owner, $partner)?->id,
        ])->save();
    }

    expect(PartnerAccess::allows($member, 'partners.portal.access', $partner))->toBeFalse()
        ->and(PartnerAccess::allows($union, 'partners.portal.access', $partner))->toBeFalse()
        ->and(PartnerAccess::partnersFor($member))->toBeEmpty();
});

it('reads the role permissions once per request', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    PartnerAccess::forget($owner);

    $this->assertQueryCountBelow(1, function () use ($owner, $partner) {
        foreach (PARTNER_PERMISSIONS as $permission) {
            PartnerAccess::allows($owner, $permission, $partner);
        }
        PartnerAccess::canEnter($owner, $partner);
    });
});
