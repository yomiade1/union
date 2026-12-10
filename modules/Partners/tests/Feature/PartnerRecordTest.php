<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerTier;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;

/**
 * Runs a write in a savepoint so a refused statement does not end the test's transaction.
 */
function refusedByDatabase(Closure $write): void
{
    expect(fn () => DB::transaction($write))->toThrow(QueryException::class);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makeLocation(Partner $partner, array $attributes = []): PartnerLocation
{
    $location = new PartnerLocation;
    $location->forceFill([
        'partner_id' => $partner->id,
        'name' => 'Allen Avenue',
        'address' => '12 Allen Avenue, Ikeja',
        'state' => 'LA',
        ...$attributes,
    ])->save();

    return $location;
}

it('makes a draft standard partner with a primary brand', function () {
    $partner = $this->partner();

    expect($partner->status)->toBe(PartnerStatus::Draft)
        ->and($partner->tier)->toBe(PartnerTier::Standard)
        ->and($partner->type?->slug)->toBe('local_business')
        ->and($partner->category?->slug)->toBe('pharmacy')
        ->and($partner->state)->toBe('LA')
        ->and($partner->primaryBrand?->is_primary)->toBeTrue()
        ->and($partner->isEditable())->toBeTrue()
        ->and($partner->isLive())->toBeFalse()
        ->and($this->partner([], 'live')->isLive())->toBeTrue();
});

it('refuses an unknown status or tier', function () {
    $partner = $this->partner();

    refusedByDatabase(fn () => DB::table('partners')->where('id', $partner->id)->update(['status' => 'open']));
    refusedByDatabase(fn () => DB::table('partners')->where('id', $partner->id)->update(['tier' => 'gold']));
    refusedByDatabase(fn () => DB::table('partners')->where('id', $partner->id)->update(['cac_type' => 'ltd']));
    refusedByDatabase(fn () => DB::table('partners')->where('id', $partner->id)->update(['locations_estimate' => 0]));

    expect($partner->refresh()->status)->toBe(PartnerStatus::Draft);
});

it('accepts the rejected status (S5.01)', function () {
    $partner = $this->partner();

    DB::table('partners')->where('id', $partner->id)->update(['status' => 'rejected', 'reapply_after' => '2027-04-11']);

    expect($partner->refresh()->status)->toBe(PartnerStatus::Rejected)
        ->and($partner->reapply_after?->toDateString())->toBe('2027-04-11')
        ->and(PartnerStatus::Rejected->label())->toBe('Not accepted');
});

it('refuses a state that is not Nigerian', function () {
    $partner = $this->partner();

    refusedByDatabase(fn () => DB::table('partners')->where('id', $partner->id)->update(['state' => 'XX']));
    refusedByDatabase(fn () => makeLocation($partner, ['state' => 'ZZ']));

    expect(makeLocation($partner, ['state' => 'FC'])->exists)->toBeTrue();
});

it('stores the tax number encrypted', function () {
    $partner = $this->partner();
    $partner->forceFill(['tin' => '12345678-0001'])->save();

    $raw = DB::table('partners')->where('id', $partner->id)->value('tin');
    expect($raw)->toBeString()
        ->and($raw)->not->toContain('12345678')
        ->and($partner->refresh()->tin)->toBe('12345678-0001');
});

it('soft deletes a partner', function () {
    $partner = $this->partner();
    $partner->delete();

    expect(Partner::query()->count())->toBe(0)
        ->and(Partner::query()->withTrashed()->count())->toBe(1)
        ->and(DB::table('partners')->where('id', $partner->id)->value('deleted_at'))->not->toBeNull();
});

it('refuses a latitude without a longitude and a point outside Nigeria', function () {
    $partner = $this->partner();

    refusedByDatabase(fn () => makeLocation($partner, ['lat' => 6.6018]));
    refusedByDatabase(fn () => makeLocation($partner, ['lat' => 51.5072, 'lng' => -0.1276]));

    $location = makeLocation($partner, ['lat' => 6.6018, 'lng' => 3.3515]);
    expect((float) $location->refresh()->lat)->toBe(6.6018);
});

it('allows one primary brand per partner', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);

    $brand = new PartnerBrand;
    $brand->forceFill(['partner_id' => $partner->id, 'name' => 'Second', 'slug' => 'second'])->save();
    expect($brand->is_primary)->toBeFalse();

    refusedByDatabase(function () use ($partner): void {
        $again = new PartnerBrand;
        $again->forceFill(['partner_id' => $partner->id, 'name' => 'Third', 'slug' => 'third', 'is_primary' => true])->save();
    });

    expect(PartnerBrand::query()->where('is_primary', true)->count())->toBe(2)
        ->and($other->primaryBrand?->exists)->toBeTrue();
});

it('builds the location address key without case or extra spaces', function () {
    $partner = $this->partner();
    $one = makeLocation($partner, ['name' => 'Allen  Avenue', 'address' => '12 Allen Avenue,  Ikeja']);
    $two = makeLocation($partner, ['name' => ' allen avenue ', 'address' => '12 ALLEN AVENUE, IKEJA.']);
    $elsewhere = makeLocation($partner, ['name' => 'Allen Avenue', 'address' => '12 Allen Avenue, Ikeja', 'state' => 'OG']);

    expect($one->address_key)->toHaveLength(40)
        ->and($two->address_key)->toBe($one->address_key)
        ->and($elsewhere->address_key)->not->toBe($one->address_key);
});
