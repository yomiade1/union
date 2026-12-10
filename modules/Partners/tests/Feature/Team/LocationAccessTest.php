<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\LocationAccess;
use Modules\Partners\Support\PartnerRoles;

it('gives all open shops or the chosen ones, never closed shops', function () {
    $partner = $this->livePartner();
    $ikeja = PartnerLocation::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    $yaba = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'name' => 'Ade Yaba', 'state' => 'LA']);
    $closed = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'name' => 'Ade Ajah', 'state' => 'LA', 'status' => 'closed']);
    $owner = $this->partnerUser($partner);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);
    $row = PartnerUser::query()->where('user_id', $cashier->id)->sole();
    $row->forceFill(['all_locations' => false])->save();
    $row->locations()->attach([$yaba->id, $closed->id]);

    expect(LocationAccess::locationsFor($owner, $partner)->pluck('id')->sort()->values()->all())->toBe([$ikeja->id, $yaba->id])
        ->and(LocationAccess::locationsFor($cashier, $partner)->pluck('id')->all())->toBe([$yaba->id])
        ->and(LocationAccess::allows($cashier, $partner, $yaba))->toBeTrue()
        ->and(LocationAccess::allows($cashier, $partner, $ikeja))->toBeFalse()
        ->and(LocationAccess::allows($cashier, $partner, $closed))->toBeFalse();
});

it('gives a removed person no shops', function () {
    $partner = $this->livePartner();
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);
    PartnerUser::query()->where('user_id', $cashier->id)->update(['status' => 'removed']);

    expect(LocationAccess::locationsFor($cashier, $partner))->toBeEmpty();
});

it('reads the shops once per request', function () {
    $partner = $this->livePartner();
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);
    LocationAccess::locationsFor($cashier, $partner);

    DB::enableQueryLog();
    LocationAccess::locationsFor($cashier, $partner);
    LocationAccess::locationsFor($cashier, $partner);
    expect(DB::getQueryLog())->toBeEmpty();
});
