<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Taxonomy\Term;
use Modules\Partners\Actions\DeleteBrand;
use Modules\Partners\Actions\MakePrimaryBrand;
use Modules\Partners\Actions\SaveBrand;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadBrandLogo;
use Modules\Partners\Data\BrandData;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\CreateBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\EditBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\ListBrands;
use Modules\Partners\Support\PartnerRoles;

function brandsPartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

function categoryId(string $slug): int
{
    return Term::query()->where('taxonomy', 'partner_category')->where('slug', $slug)->sole()->id;
}

function brandRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'brand')->sole();
}

function primaryOf(Partner $partner): PartnerBrand
{
    return PartnerBrand::query()->where('partner_id', $partner->id)->where('is_primary', true)->sole();
}

const LONG_ENOUGH = 'Medicines, health checks and baby care in Ikeja.';

beforeEach(function () {
    Storage::fake('public');
});

it('creates, edits, makes primary and deletes a brand through the portal', function () {
    $partner = brandsPartner();
    $this->asPartnerUser($partner);

    $this->get(BrandResource::getUrl('index'))->assertOk()
        ->assertSee('Brands')
        ->assertSee('Adebayo Stores')
        ->assertSee('Primary')
        ->assertSee('data-help="partners.portal.brands"', false);
    $this->get(BrandResource::getUrl('create'))->assertOk()
        ->assertSee('Description (English)')
        ->assertSee('Description (Hausa, optional)')
        ->assertSee('data-help="partners.portal.brand_edit"', false);

    Livewire::test(CreateBrand::class)
        ->fillForm(['name' => 'Ade Kids', 'description' => ['en' => 'Toys and clothes for children.'], 'categories' => [(string) categoryId('clothing')]])
        ->call('create')
        ->assertHasNoFormErrors();

    $kids = PartnerBrand::query()->where('name', 'Ade Kids')->sole();
    expect($kids->is_primary)->toBeFalse()
        ->and($kids->slug)->toBe('ade-kids')
        ->and($kids->description)->toBe(['en' => 'Toys and clothes for children.'])
        ->and($kids->category_term_ids)->toBe([categoryId('clothing')]);

    Livewire::test(EditBrand::class, ['record' => $kids->ulid])
        ->assertFormSet(['name' => 'Ade Kids'])
        ->fillForm(['name' => 'Ade Kiddies', 'description' => ['en' => 'Toys and clothes for children.', 'yo' => 'Àwọn nǹkan ìṣeré']])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($kids->refresh()->name)->toBe('Ade Kiddies')
        ->and($kids->description)->toBe(['en' => 'Toys and clothes for children.', 'yo' => 'Àwọn nǹkan ìṣeré']);
    $entry = AuditEntry::query()->where('action', 'partners.brand.saved')->latest('id')->first();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'brand' => $kids->ulid, 'fields' => ['name', 'description']]);

    Livewire::test(EditBrand::class, ['record' => $kids->ulid])->callAction('makePrimary')->assertNotified('This is now your primary brand.');
    expect($kids->refresh()->is_primary)->toBeTrue()
        ->and(PartnerBrand::query()->where('partner_id', $partner->id)->where('is_primary', true)->count())->toBe(1);

    $old = PartnerBrand::query()->where('name', 'Adebayo Stores')->sole();
    $location = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'brand_id' => $old->id]);
    Livewire::test(EditBrand::class, ['record' => $old->ulid])
        ->assertActionVisible('delete')
        ->callAction('delete')
        ->assertRedirect(BrandResource::getUrl('index'));
    expect(PartnerBrand::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and($location->refresh()->brand_id)->toBeNull()
        ->and(AuditEntry::query()->where('action', 'partners.brand.deleted')->exists())->toBeTrue();

    Livewire::test(EditBrand::class, ['record' => $kids->ulid])->assertActionHidden('delete')->assertActionHidden('makePrimary');
    expect(fn () => app(DeleteBrand::class)->handle($this->partnerUser($partner), $kids->refresh()))->toThrow(LogicException::class);
});

it('keeps brand names unique per partner, ignoring case', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    $other = brandsPartner();

    expect(fn () => app(SaveBrand::class)->handle($user, $partner, null, new BrandData('ADEBAYO stores')))->toThrow(ValidationException::class);
    // Another partner may use the same name.
    expect(app(SaveBrand::class)->handle($this->partnerUser($other), $other, null, new BrandData('Ade Kids'))->name)->toBe('Ade Kids');

    $this->asPartnerUser($partner);
    Livewire::test(CreateBrand::class)->fillForm(['name' => 'adebayo Stores'])->call('create')
        ->assertHasFormErrors(['name' => 'You already have a brand with this name']);
});

it('refuses restricted and inactive categories', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    Term::query()->where('taxonomy', 'partner_category')->where('slug', 'electronics')->update(['active' => false]);

    foreach (['betting', 'electronics'] as $slug) {
        try {
            app(SaveBrand::class)->handle($user, $partner, null, new BrandData('Ade '.$slug, [], [categoryId($slug)]));
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            expect($e->errors())->toBe(['categories' => ['Choose categories from the list']]);
        }
    }

    $this->asPartnerUser($partner);
    $this->get(BrandResource::getUrl('create'))->assertOk()->assertSee('Pharmacy')->assertDontSee('Betting')->assertDontSee('Electronics');
});

it('stops at partners.brands.max brands', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.brands.max', 2);

    app(SaveBrand::class)->handle($user, $partner, null, new BrandData('Ade Kids'));

    try {
        app(SaveBrand::class)->handle($user, $partner, null, new BrandData('Ade Home'));
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['brands' => ['You can have up to 2 brands. Delete one to add another.']]);
    }
});

it('refuses a Cashier and allows a Business manager', function () {
    $partner = brandsPartner();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(BrandResource::getUrl('index'))->assertForbidden();
    $this->get(BrandResource::getUrl('edit', ['record' => primaryOf($partner)]))->assertForbidden();

    $manager = $this->asPartnerUser($partner, PartnerRoles::MANAGER);
    $this->get(BrandResource::getUrl('index'))->assertOk();
    expect(app(SaveBrand::class)->handle($manager, $partner, null, new BrandData('Ade Kids'))->exists)->toBeTrue();
});

it('refuses changes while the partner is in review, and allows them once live', function () {
    $submitted = brandsPartner('submitted');
    expect(fn () => app(SaveBrand::class)->handle($this->partnerUser($submitted), $submitted, primaryOf($submitted), new BrandData('New name')))
        ->toThrow(ValidationException::class);

    $live = brandsPartner('live');
    expect(app(SaveBrand::class)->handle($this->partnerUser($live), $live, primaryOf($live), new BrandData('New name', ['en' => LONG_ENOUGH]))->name)
        ->toBe('New name');
});

it('passes the brand task when the primary brand has a description and a logo, not without', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    expect(brandRow($partner)->status)->toBe(RequirementStatus::Missing);

    app(SaveBrand::class)->handle($user, $partner, primaryOf($partner), new BrandData('Adebayo Stores', ['en' => 'Too short.']));
    expect(brandRow($partner)->status)->toBe(RequirementStatus::Missing);

    app(SaveBrand::class)->handle($user, $partner, primaryOf($partner), new BrandData('Adebayo Stores', ['en' => LONG_ENOUGH]));
    expect(brandRow($partner)->status)->toBe(RequirementStatus::Missing);

    app(UploadBrandLogo::class)->handle($user, primaryOf($partner), Illuminate\Http\UploadedFile::fake()->image('logo.png', 400, 400));
    expect(brandRow($partner)->status)->toBe(RequirementStatus::Passed);

    // A new primary brand with no description sends the task back to do.
    $kids = app(SaveBrand::class)->handle($user, $partner, null, new BrandData('Ade Kids'));
    app(MakePrimaryBrand::class)->handle($user, $kids);
    expect(brandRow($partner)->status)->toBe(RequirementStatus::Missing);
});

it('needs no logo when the requirement does not ask for one', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    Modules\Partners\Models\Requirement::query()->where('key', 'brand')->update(['rules' => json_encode(['needs_logo' => false])]);

    app(SaveBrand::class)->handle($user, $partner, primaryOf($partner), new BrandData('Adebayo Stores', ['en' => LONG_ENOUGH]));

    expect(brandRow($partner)->status)->toBe(RequirementStatus::Passed);
});

it('blocks Send for review while the brand task is undone, with the real task pages', function () {
    $partner = brandsPartner();
    $user = $this->partnerUser($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'brand')
        ->update(['status' => RequirementStatus::Passed->value]);

    expect(fn () => app(SubmitPartnerForReview::class)->handle($user, $partner))->toThrow(ValidationException::class);

    app(SaveBrand::class)->handle($user, $partner, primaryOf($partner), new BrandData('Adebayo Stores', ['en' => LONG_ENOUGH]));
    app(UploadBrandLogo::class)->handle($user, primaryOf($partner), Illuminate\Http\UploadedFile::fake()->image('logo.png', 400, 400));
    app(SubmitPartnerForReview::class)->handle($user, $partner->refresh());

    expect($partner->refresh()->status->value)->toBe('submitted');
});

it('links the brand task to the primary brand page', function () {
    $partner = brandsPartner();
    $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid)->assertOk()
        ->assertSee(BrandResource::getUrl('edit', ['record' => primaryOf($partner)]), false);
});

it('never shows another partner\'s brand', function () {
    $other = brandsPartner();
    $theirs = PartnerBrand::factory()->create(['partner_id' => $other->id, 'name' => 'Their Secret Brand']);
    $partner = brandsPartner();
    $this->asPartnerUser($partner);

    $this->get(BrandResource::getUrl('index'))->assertOk()->assertDontSee('Their Secret Brand');
    $this->get(BrandResource::getUrl('edit', ['record' => $theirs]))->assertNotFound();
    $this->post(route('filament.partner.partners.brands.logo', ['tenant' => $partner->ulid, 'brand' => $theirs->ulid]), [
        'logo' => Illuminate\Http\UploadedFile::fake()->image('logo.png', 400, 400),
    ])->assertNotFound();
});

it('lists brands in a few queries whatever their number', function () {
    $partner = brandsPartner();
    $user = $this->asPartnerUser($partner);
    foreach (range(1, 6) as $i) {
        app(SaveBrand::class)->handle($user, $partner, null, new BrandData("Ade Brand {$i}", [], [categoryId('pharmacy'), categoryId('groceries')]));
    }
    app(UploadBrandLogo::class)->handle($user, primaryOf($partner), Illuminate\Http\UploadedFile::fake()->image('logo.png', 400, 400));
    Livewire::test(ListBrands::class);

    $this->assertQueryCountBelow(10, fn () => Livewire::test(ListBrands::class)->assertSee('Ade Brand 6')->assertSee('Groceries and food, Pharmacy'));
});

it('lets staff with partners.partners.manage change brands of an assisted draft only', function (array $attributes, string $status) {
    Storage::fake('public');
    $staff = $this->staff(['partners.partners.view', 'partners.partners.manage']);
    $assisted = brandsPartner();
    $assisted->forceFill(['assisted' => true])->save();

    $brand = app(SaveBrand::class)->handle($staff, $assisted, null, new BrandData('Ade Kids', ['en' => 'Toys and clothes for children.']));
    app(UploadBrandLogo::class)->handle($staff, $brand, Illuminate\Http\UploadedFile::fake()->image('logo.jpg', 400, 400));
    app(MakePrimaryBrand::class)->handle($staff, $brand);
    app(DeleteBrand::class)->handle($staff, primaryOf($assisted)->is($brand) ? PartnerBrand::query()->where('partner_id', $assisted->id)->where('is_primary', false)->firstOrFail() : $brand);

    $other = brandsPartner($status);
    $other->forceFill($attributes)->save();
    PartnerBrand::factory()->for($other)->create(['name' => 'Second']);
    $theirs = PartnerBrand::query()->where('partner_id', $other->id)->where('is_primary', false)->firstOrFail();
    $refused = Illuminate\Auth\Access\AuthorizationException::class;

    expect(fn () => app(SaveBrand::class)->handle($staff, $other, null, new BrandData('Ade Kids', ['en' => 'Toys and clothes for children.'])))->toThrow($refused)
        ->and(fn () => app(SaveBrand::class)->handle($staff, $other, $theirs, new BrandData('Renamed')))->toThrow($refused)
        ->and(fn () => app(UploadBrandLogo::class)->handle($staff, $theirs, Illuminate\Http\UploadedFile::fake()->image('logo.jpg', 400, 400)))->toThrow($refused)
        ->and(fn () => app(MakePrimaryBrand::class)->handle($staff, $theirs))->toThrow($refused)
        ->and(fn () => app(DeleteBrand::class)->handle($staff, $theirs))->toThrow($refused);
})->with([
    'self-applied draft' => [['assisted' => false], 'draft'],
    'assisted, sent for review' => [['assisted' => true], 'submitted'],
    'assisted, live' => [['assisted' => true], 'live'],
]);

it('still refuses staff without partners.partners.manage on an assisted draft brand', function () {
    $staff = $this->staff(['partners.partners.view']);
    $partner = brandsPartner();
    $partner->forceFill(['assisted' => true])->save();

    expect(fn () => app(SaveBrand::class)->handle($staff, $partner, null, new BrandData('Ade Kids')))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
