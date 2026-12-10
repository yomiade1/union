<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Offers\Models\Offer;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

it('checks the discount fields per type', function (array $attributes) {
    $partner = $this->livePartner();

    expect(fn () => $this->offer($partner, $attributes))->toThrow(QueryException::class);
})->with([
    'percent without bps' => [['discount_type' => 'percent', 'discount_bps' => null]],
    'percent over 100%' => [['discount_type' => 'percent', 'discount_bps' => 10001]],
    'amount without kobo' => [['discount_type' => 'amount', 'discount_bps' => null, 'discount_kobo' => null]],
    'fixed price without normal price' => [['discount_type' => 'fixed_price', 'discount_bps' => null, 'discount_kobo' => 350000]],
    'fixed price above normal' => [['discount_type' => 'fixed_price', 'discount_bps' => null, 'discount_kobo' => 500000, 'normal_price_kobo' => 400000]],
    'no English title' => [['title' => ['yo' => 'Ẹ̀dínwó']]],
]);

it('refuses an unknown type in the database', function () {
    $offer = $this->offer($this->livePartner());

    expect(fn () => DB::table('offers')->where('id', $offer->id)->update(['type' => 'lottery']))->toThrow(QueryException::class);
});

it('keeps the end after the start', function () {
    $partner = $this->livePartner();

    expect(fn () => $this->offer($partner, ['starts_at' => now(), 'ends_at' => now()->subDay()]))->toThrow(QueryException::class);
});

it('encrypts the code salt and writes the saving text', function () {
    $offer = $this->offer($this->livePartner());

    expect(DB::table('offers')->value('code_salt'))->not->toBe($offer->code_salt)
        ->and(strlen($offer->code_salt))->toBe(32)
        ->and($offer->savingText())->toBe('15% off')
        ->and($this->offer($offer->partner, ['discount_type' => 'amount', 'discount_bps' => null, 'discount_kobo' => 50000])->savingText())->toBe('₦500 off')
        ->and($this->offer($offer->partner, ['discount_type' => 'fixed_price', 'discount_bps' => null, 'discount_kobo' => 350000, 'normal_price_kobo' => 400000])->savingText())->toBe('₦3,500');
});

it('soft deletes', function () {
    $offer = $this->offer($this->livePartner());
    $offer->delete();

    expect(Offer::query()->withoutGlobalScope(PartnerScope::class)->find($offer->id))->toBeNull()
        ->and(Offer::query()->withoutGlobalScope(PartnerScope::class)->withTrashed()->find($offer->id))->not->toBeNull();
});

it('runs at open locations only, leaving out closed and pending ones', function () {
    $partner = $this->livePartner();
    $ikeja = PartnerLocation::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    $closed = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'status' => 'closed']);
    $pending = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'status' => 'pending', 'state' => 'KN']);
    $yaba = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'name' => 'Ade Yaba']);

    $all = $this->offer($partner);
    $some = $this->offer($partner, ['all_locations' => false]);
    $some->chosenLocations()->attach([$yaba->id, $closed->id, $pending->id]);

    expect($all->locations()->pluck('partner_locations.id')->sort()->values()->all())->toBe(collect([$ikeja->id, $yaba->id])->sort()->values()->all())
        ->and($some->locations()->pluck('partner_locations.id')->all())->toBe([$yaba->id]);
});
