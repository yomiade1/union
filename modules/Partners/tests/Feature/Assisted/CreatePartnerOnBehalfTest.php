<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\CreatePartnerOnBehalf;
use Modules\Partners\Data\AssistedPartnerData;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\CreatePartner;
use Modules\Partners\Scopes\PartnerScope;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

beforeEach(function () {
    $this->readyForPartnerApplications();
    Notification::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function assistedData(array $overrides = []): AssistedPartnerData
{
    return new AssistedPartnerData(...$overrides + [
        'businessName' => 'Mama Put Kitchen',
        'type' => 'local_business',
        'category' => 'restaurants',
        'state' => 'LA',
        'locations' => '2',
        'contactName' => 'Chidinma Obi',
        'phone' => '0803 555 0101',
        'email' => 'Chidinma@MamaPut.example',
    ]);
}

function partnerManager(): User
{
    return test()->staff(['core.admin.access', 'partners.partners.manage', 'partners.partners.view']);
}

it('creates an assisted draft with its primary brand and checklist, and no user', function () {
    $staff = partnerManager();
    $users = User::query()->count();

    $partner = app(CreatePartnerOnBehalf::class)->handle($staff, assistedData());

    expect($partner->status)->toBe(PartnerStatus::Draft)
        ->and($partner->assisted)->toBeTrue()
        ->and($partner->created_by_user_id)->toBe($staff->id)
        ->and($partner->trading_name)->toBe('Mama Put Kitchen')
        ->and($partner->contact_email)->toBe('chidinma@mamaput.example')
        ->and($partner->contact_phone_e164)->toBe('+2348035550101')
        ->and($partner->contact_phone_confirmed_at)->toBeNull()
        ->and($partner->locations_estimate)->toBe(2)
        ->and($partner->handed_over_at)->toBeNull()
        ->and(PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->where('is_primary', true)->value('name'))->toBe('Mama Put Kitchen')
        ->and(PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->pluck('requirement_key')->all())->toContain('agreement', 'business_details')
        ->and(User::query()->count())->toBe($users)
        ->and(PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->count())->toBe(0);
});

it('refuses a restricted category with the apply form\'s message', function () {
    expect(fn () => app(CreatePartnerOnBehalf::class)->handle(partnerManager(), assistedData(['category' => 'betting'])))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['category'][0])->toStartWith('We do not list Betting businesses on'))
        ->and(Partner::query()->withoutGlobalScope(PartnerScope::class)->count())->toBe(0);
});

it('says what to fix for missing or wrong values', function () {
    try {
        app(CreatePartnerOnBehalf::class)->handle(partnerManager(), assistedData(['businessName' => ' ', 'state' => 'XX', 'phone' => '12', 'email' => 'not an email', 'locations' => '0']));
        $errors = [];
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }

    expect(array_keys($errors))->toEqualCanonicalizing(['business_name', 'state', 'phone', 'email', 'locations'])
        ->and($errors['business_name'][0])->toBe('Enter your business name');
});

it('refuses an email held by another kind of account', function () {
    $member = User::factory()->create(['email' => 'ada@example.com']);

    expect(fn () => app(CreatePartnerOnBehalf::class)->handle(partnerManager(), assistedData(['email' => 'ADA@example.com'])))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['email'][0])->toBe('This email is already used by another kind of account.'));
});

it('flags a partner that looks like one already listed', function () {
    $existing = $this->partner(['trading_name' => 'Ade Stores', 'state' => 'KN', 'contact_phone_e164' => '+2348035550101',
        'contact_phone_hash' => App\Support\Phone\PhoneNumber::fromE164('+2348035550101')->hash()]);
    $similar = $this->partner(['trading_name' => 'Mama Put Kitchens', 'state' => 'LA']);

    $partner = app(CreatePartnerOnBehalf::class)->handle(partnerManager(), assistedData());

    $flags = collect($partner->refresh()->flags)->keyBy('flag');
    expect($flags->keys()->all())->toEqualCanonicalizing(['duplicate_phone', 'duplicate_name'])
        ->and($flags['duplicate_phone']['detail']['partners'])->toBe([$existing->ulid])
        ->and($flags['duplicate_name']['detail']['partners'])->toBe([$similar->ulid]);
});

it('refuses staff without partners.partners.manage', function () {
    $staff = $this->staff(['core.admin.access', 'partners.partners.view']);

    expect(fn () => app(CreatePartnerOnBehalf::class)->handle($staff, assistedData()))->toThrow(AuthorizationException::class)
        ->and(Partner::query()->withoutGlobalScope(PartnerScope::class)->count())->toBe(0);
});

it('audits the creation without the contact details', function () {
    $staff = partnerManager();
    $partner = app(CreatePartnerOnBehalf::class)->handle($staff, assistedData());

    $entry = AuditEntry::query()->where('action', 'partners.partner.created_on_behalf')->sole();
    expect($entry->actor_id)->toBe($staff->id)
        ->and($entry->meta)->toEqual(['partner' => $partner->ulid])
        ->and($entry->after)->toEqual(['status' => 'draft', 'type' => 'local_business', 'state' => 'LA']);
    expect(json_encode($entry->toArray()))->not->toContain('mamaput.example')->not->toContain('5550101');
});

it('creates through the admin page and opens the partner', function () {
    $this->actingAs(partnerManager());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    $this->get(PartnerResource::getUrl('create'))->assertOk()
        ->assertSee('data-help="partners.admin.partner_create"', false);

    Livewire::test(CreatePartner::class)
        ->fillForm([
            'business_name' => 'Mama Put Kitchen',
            'type' => 'local_business',
            'category' => 'restaurants',
            'state' => 'LA',
            'locations' => 2,
            'contact_name' => 'Chidinma Obi',
            'phone' => '0803 555 0101',
            'email' => 'chidinma@mamaput.example',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(PartnerResource::getUrl('view', ['record' => Partner::query()->withoutGlobalScope(PartnerScope::class)->sole()]));

    Livewire::test(CreatePartner::class)
        ->fillForm(['business_name' => 'Lucky Bets', 'type' => 'local_business', 'category' => 'betting', 'state' => 'LA', 'locations' => 1,
            'contact_name' => 'Ade Bello', 'phone' => '0803 555 0102', 'email' => 'ade@lucky.example'])
        ->call('create')
        ->assertHasFormErrors(['category']);
});
