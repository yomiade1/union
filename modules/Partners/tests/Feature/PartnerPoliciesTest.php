<?php

declare(strict_types=1);

use Modules\Identity\Models\User;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerRoles;

it('lets owners and managers view and update a partner, and cashiers only view', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);

    expect($owner->can('view', $partner))->toBeTrue()
        ->and($owner->can('update', $partner))->toBeTrue()
        ->and($manager->can('view', $partner))->toBeTrue()
        ->and($manager->can('update', $partner))->toBeTrue()
        ->and($cashier->can('view', $partner))->toBeTrue()
        ->and($cashier->can('update', $partner))->toBeFalse();
});

it('lets staff view and update only with the platform permission', function () {
    $partner = $this->partner();
    $viewer = $this->staff(['partners.partners.view']);
    $manager = $this->staff(['partners.partners.manage']);
    $nobody = $this->staff(['core.admin.access']);

    expect($viewer->can('view', $partner))->toBeTrue()
        ->and($viewer->can('update', $partner))->toBeFalse()
        ->and($manager->can('update', $partner))->toBeTrue()
        ->and($nobody->can('view', $partner))->toBeFalse()
        ->and($nobody->can('update', $partner))->toBeFalse();
});

it('refuses partner updates once the partner is submitted', function () {
    $partner = $this->partner([], 'submitted');
    $owner = $this->partnerUser($partner);
    $staff = $this->staff(['partners.partners.manage']);

    expect($owner->can('view', $partner))->toBeTrue()
        ->and($owner->can('update', $partner))->toBeFalse()
        ->and($staff->can('update', $partner))->toBeTrue();
});

it('needs the brand or location permission to change brands and locations', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $brand = $partner->primaryBrand;
    $location = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'brand_id' => $brand?->id]);
    $owner = $this->partnerUser($partner);
    $finance = $this->partnerUser($partner, PartnerRoles::FINANCE);
    $elsewhere = $this->partnerUser($other);
    $staff = $this->staff(['partners.partners.manage']);

    $check = fn (User $user): array => [
        $user->can('view', $brand), $user->can('create', [PartnerBrand::class, $partner]), $user->can('update', $brand), $user->can('delete', $brand),
        $user->can('view', $location), $user->can('create', [PartnerLocation::class, $partner]), $user->can('update', $location), $user->can('delete', $location),
    ];

    expect($check($owner))->toBe(array_fill(0, 8, true))
        ->and($check($finance))->toBe([true, false, false, false, true, false, false, false])
        ->and($check($elsewhere))->toBe(array_fill(0, 8, false))
        ->and($check($staff))->toBe([false, true, true, true, false, true, true, true]);
});

it('keeps partner users inside their partner', function () {
    $this->seed(Database\Seeders\RolesSeeder::class);

    $this->assertCannotSeeAcrossPartners(PartnerUser::class, function ($partner): PartnerUser {
        $this->partnerUser($partner, PartnerRoles::CASHIER);

        return PartnerUser::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->latest('id')->firstOrFail();
    });
});
