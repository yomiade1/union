<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\CloseLocation;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\CreateLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\EditLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\ListLocations;
use Modules\Partners\Support\PartnerRoles;

function locationsPartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

function locationsRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'locations')->sole();
}

/**
 * @param  array<string, mixed>  $overrides
 */
function shopData(array $overrides = []): LocationData
{
    return new LocationData(...$overrides + [
        'name' => 'Adebayo Stores Ikeja',
        'address' => '12 Allen Avenue, Ikeja',
        'state' => 'LA',
        'hours' => ['mon' => [['08:00', '20:00']]],
    ]);
}

/**
 * Form state for the seven days: Monday to Friday 8am to 8pm, Saturday 9am to 2pm, Sunday closed.
 *
 * @return array<string, array<string, mixed>>
 */
function hoursForm(): array
{
    $days = [];
    foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $day) {
        $days[$day] = ['closed' => false, 'open' => '08:00', 'close' => '20:00'];
    }
    $days['sat'] = ['closed' => false, 'open' => '09:00', 'close' => '14:00'];
    $days['sun'] = ['closed' => true, 'open' => null, 'close' => null];

    return $days;
}

function shopError(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }
    test()->fail('Expected a refusal.');
}

it('creates a location with hours, edits it and closes it through the portal', function () {
    $partner = locationsPartner();
    $this->asPartnerUser($partner);

    $this->get(LocationResource::getUrl('index'))->assertOk()
        ->assertSee('Locations')
        ->assertSee('data-help="partners.portal.locations"', false);
    $this->get(LocationResource::getUrl('create'))->assertOk()
        ->assertSee('Where it is')
        ->assertSee('Opening hours')
        ->assertSee('From a map app: press and hold your shop, then copy the numbers.')
        ->assertSee('type="time"', false)
        ->assertSee('data-help="partners.portal.location_edit"', false);

    Livewire::test(CreateLocation::class)
        ->fillForm([
            'name' => 'Adebayo Stores Ikeja',
            'address' => '12 Allen Avenue, Ikeja',
            'state' => 'LA',
            'lga' => 'Ikeja',
            'phone' => '0803 412 7756',
            'lat' => '6.601838',
            'lng' => '3.351486',
            'hours' => hoursForm(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $location = PartnerLocation::query()->where('partner_id', $partner->id)->sole();
    expect($location->name)->toBe('Adebayo Stores Ikeja')
        ->and($location->phone_e164)->toBe('+2348034127756')
        ->and($location->lat)->toBe('6.601838')
        ->and($location->brand_id)->toBeNull()
        ->and($location->hours['mon'])->toBe([['08:00', '20:00']])
        ->and($location->hours['sun'])->toBe([])
        ->and($location->status)->toBe(LocationStatus::Active);
    $entry = AuditEntry::query()->where('action', 'partners.location.saved')->latest('id')->first();
    expect($entry->meta['location'])->toBe($location->ulid);

    Livewire::test(EditLocation::class, ['record' => $location->ulid])
        ->assertFormSet(['name' => 'Adebayo Stores Ikeja', 'hours.sat.open' => '09:00', 'hours.sun.closed' => true])
        ->fillForm(['name' => 'Adebayo Stores Allen'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($location->refresh()->name)->toBe('Adebayo Stores Allen');
    $entry = AuditEntry::query()->where('action', 'partners.location.saved')->latest('id')->first();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'location' => $location->ulid, 'fields' => ['name']]);

    $this->get(LocationResource::getUrl('index'))->assertOk()->assertSee('Adebayo Stores Allen')->assertSee('Lagos');

    Livewire::test(ListLocations::class)
        ->callTableAction('close', $location)
        ->assertNotified('Location marked as closed.');
    expect($location->refresh()->status)->toBe(LocationStatus::Closed)
        ->and(AuditEntry::query()->where('action', 'partners.location.closed')->exists())->toBeTrue();
});

it('copies Monday to Tuesday to Friday', function () {
    $partner = locationsPartner();
    $this->asPartnerUser($partner);
    $days = hoursForm();
    $days['mon'] = ['closed' => false, 'open' => '07:30', 'close' => '18:00'];

    Livewire::test(CreateLocation::class)
        ->fillForm(['hours' => $days])
        ->callFormComponentAction('opening_hours', 'copyMonday')
        ->assertFormSet(['hours.fri.open' => '07:30', 'hours.tue.close' => '18:00', 'hours.sat.open' => '09:00']);
});

it('refuses a duplicate name and address within the partner only', function () {
    $partner = locationsPartner();
    $user = $this->partnerUser($partner);
    app(SaveLocation::class)->handle($user, $partner, null, shopData());

    expect(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData([
        'name' => 'ADEBAYO stores, ikeja', 'address' => '12 Allen Avenue  Ikeja',
    ]))))->toBe(['name' => ['You already have a location with this name and address.']]);

    $other = locationsPartner();
    expect(app(SaveLocation::class)->handle($this->partnerUser($other), $other, null, shopData())->exists)->toBeTrue();
});

it('refuses coordinates outside Nigeria and one of the pair', function () {
    $partner = locationsPartner();
    $user = $this->partnerUser($partner);

    expect(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['lat' => '51.5072', 'lng' => '-0.1276']))))
        ->toHaveKey('lat')
        ->and(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['lat' => '6.6']))))
        ->toHaveKey('lng')
        ->and(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['phone' => '+44 20 7946 0958']))))
        ->toHaveKey('phone')
        ->and(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['hours' => ['mon' => [['20:00', '08:00']]]]))))
        ->toHaveKey('hours.mon')
        ->and(PartnerLocation::query()->where('partner_id', $partner->id)->count())->toBe(0);
});

it('refuses a brand of another partner', function () {
    $partner = locationsPartner();
    $theirs = PartnerBrand::factory()->create(['partner_id' => locationsPartner()->id]);
    $ours = PartnerBrand::query()->where('partner_id', $partner->id)->sole();
    $user = $this->partnerUser($partner);

    expect(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['brand' => $theirs->id]))))
        ->toBe(['brand_id' => ['Choose one of your brands']])
        ->and(app(SaveLocation::class)->handle($user, $partner, null, shopData(['brand' => $ours->id]))->brand_id)->toBe($ours->id);
});

it('stops at partners.locations.max locations', function () {
    $partner = locationsPartner();
    $user = $this->partnerUser($partner);
    app(UpdateSetting::class)->handle('system', 'partners.locations.max', 1);
    app(SaveLocation::class)->handle($user, $partner, null, shopData());

    expect(shopError(fn () => app(SaveLocation::class)->handle($user, $partner, null, shopData(['name' => 'Adebayo Stores Yaba']))))
        ->toBe(['locations' => ['You can have up to 1 locations. Mark one as closed to add another.']]);
});

it('allows changes when live and refuses them while in review', function () {
    $submitted = locationsPartner('submitted');
    expect(shopError(fn () => app(SaveLocation::class)->handle($this->partnerUser($submitted), $submitted, null, shopData())))
        ->toHaveKey('locations');

    $live = locationsPartner('live');
    $location = app(SaveLocation::class)->handle($this->partnerUser($live), $live, null, shopData());
    app(CloseLocation::class)->handle($this->partnerUser($live), $location);
    expect($location->refresh()->status)->toBe(LocationStatus::Closed);
});

it('passes the task with one location that opens one day, and back when it closes', function () {
    $partner = locationsPartner();
    $user = $this->partnerUser($partner);
    expect(locationsRow($partner)->status)->toBe(RequirementStatus::Missing);

    $location = app(SaveLocation::class)->handle($user, $partner, null, shopData(['hours' => []]));
    expect(locationsRow($partner)->status)->toBe(RequirementStatus::Missing);

    app(SaveLocation::class)->handle($user, $partner, $location, shopData(['hours' => ['sat' => [['09:00', '14:00']]]]));
    expect(locationsRow($partner)->status)->toBe(RequirementStatus::Passed);

    app(CloseLocation::class)->handle($user, $location->refresh());
    expect(locationsRow($partner)->status)->toBe(RequirementStatus::Missing);
});

it('blocks Send for review while the locations task is undone, with the real task pages', function () {
    $partner = locationsPartner();
    $user = $this->partnerUser($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'locations')
        ->update(['status' => RequirementStatus::Passed->value]);

    expect(fn () => app(SubmitPartnerForReview::class)->handle($user, $partner))->toThrow(ValidationException::class);

    app(SaveLocation::class)->handle($user, $partner, null, shopData());
    app(SubmitPartnerForReview::class)->handle($user, $partner->refresh());

    expect($partner->refresh()->status->value)->toBe('submitted');
});

it('links the locations task to the locations page', function () {
    $partner = locationsPartner();
    $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid)->assertOk()
        ->assertSee(LocationResource::getUrl('index'), false);
});

it('refuses a Cashier and allows a Business manager', function () {
    $partner = locationsPartner();
    $location = app(SaveLocation::class)->handle($this->partnerUser($partner), $partner, null, shopData());

    $cashier = $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(LocationResource::getUrl('index'))->assertForbidden();
    $this->get(LocationResource::getUrl('create'))->assertForbidden();
    $this->get(LocationResource::getUrl('edit', ['record' => $location]))->assertForbidden();
    expect(fn () => app(SaveLocation::class)->handle($cashier, $partner, null, shopData(['name' => 'Cashier shop'])))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => app(CloseLocation::class)->handle($cashier, $location))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);

    $this->asPartnerUser($partner, PartnerRoles::MANAGER);
    $this->get(LocationResource::getUrl('index'))->assertOk();
});

it('never shows another partner\'s location', function () {
    $other = locationsPartner();
    $theirs = PartnerLocation::factory()->create(['partner_id' => $other->id, 'name' => 'Their Secret Shop']);
    $partner = locationsPartner();
    $user = $this->asPartnerUser($partner);

    $this->get(LocationResource::getUrl('index'))->assertOk()->assertDontSee('Their Secret Shop');
    $this->get(LocationResource::getUrl('edit', ['record' => $theirs]))->assertNotFound();
    expect(fn () => app(SaveLocation::class)->handle($user, $partner, $theirs, shopData()))->toThrow(InvalidArgumentException::class);
});

it('lists locations in a few queries whatever their number', function () {
    $partner = locationsPartner();
    $user = $this->asPartnerUser($partner);
    $brand = PartnerBrand::query()->where('partner_id', $partner->id)->sole();
    foreach (range(1, 8) as $i) {
        app(SaveLocation::class)->handle($user, $partner, null, shopData(['name' => "Adebayo Shop {$i}", 'brand' => $brand->id]));
    }
    Livewire::test(ListLocations::class);

    $this->assertQueryCountBelow(10, fn () => Livewire::test(ListLocations::class)->assertSee('Adebayo Shop 8'));
});

it('filters by state and searches by name without putting the term in the URL', function () {
    $partner = locationsPartner();
    $user = $this->asPartnerUser($partner);
    app(SaveLocation::class)->handle($user, $partner, null, shopData(['name' => 'Ikeja Shop']));
    app(SaveLocation::class)->handle($user, $partner, null, shopData(['name' => 'Kano Shop', 'address' => '4 Bello Road, Kano', 'state' => 'KN']));

    Livewire::test(ListLocations::class)
        ->filterTable('state', 'KN')
        ->assertSee('Kano Shop')->assertDontSee('Ikeja Shop');

    Livewire::withQueryParams([])->test(ListLocations::class)
        ->set('tableSearch', 'Ikeja')
        ->assertSee('Ikeja Shop')->assertDontSee('Kano Shop')
        ->assertNoRedirect();

    $property = new ReflectionProperty(ListLocations::class, 'tableSearch');
    expect($property->getAttributes(Livewire\Attributes\Url::class))->toBe([]);
});

it('lets staff with partners.partners.manage change locations of an assisted draft only', function (array $attributes, string $status) {
    $staff = $this->staff(['partners.partners.view', 'partners.partners.manage']);
    $assisted = locationsPartner();
    $assisted->forceFill(['assisted' => true])->save();

    $location = app(SaveLocation::class)->handle($staff, $assisted, null, shopData());
    app(Modules\Partners\Actions\AddHolidayHours::class)->handle($staff, $location, now('Africa/Lagos')->addWeek()->toDateString(), true, null, null);
    app(CloseLocation::class)->handle($staff, $location);
    expect($location->refresh()->status)->toBe(LocationStatus::Closed);

    $other = locationsPartner($status);
    $other->forceFill($attributes)->save();
    $theirs = PartnerLocation::factory()->for($other)->create();

    expect(fn () => app(SaveLocation::class)->handle($staff, $other, null, shopData()))->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => app(SaveLocation::class)->handle($staff, $other, $theirs, shopData()))->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => app(CloseLocation::class)->handle($staff, $theirs))->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => app(Modules\Partners\Actions\AddHolidayHours::class)->handle($staff, $theirs, now('Africa/Lagos')->addWeek()->toDateString(), true, null, null))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
})->with([
    'self-applied draft' => [['assisted' => false], 'draft'],
    'assisted, sent for review' => [['assisted' => true], 'submitted'],
    'assisted, live' => [['assisted' => true], 'live'],
]);

it('still refuses staff without partners.partners.manage on an assisted draft', function () {
    $staff = $this->staff(['partners.partners.view']);
    $partner = locationsPartner();
    $partner->forceFill(['assisted' => true])->save();

    expect(fn () => app(SaveLocation::class)->handle($staff, $partner, null, shopData()))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
