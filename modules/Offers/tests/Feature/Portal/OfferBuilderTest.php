<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Offers\Actions\SaveOfferField;
use Modules\Offers\Models\Offer;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\BuildOffer;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\CreateOffer;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerRoles;

it('creates a deal from a template with its title and discount', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);

    Livewire::test(CreateOffer::class)->set('data.template', 'medicine')->call('create')->assertRedirect();

    $offer = Offer::query()->withoutGlobalScope(PartnerScope::class)->sole();
    expect($offer->title())->toBe('15% off all medicines')
        ->and($offer->discount_bps)->toBe(1500)
        ->and($offer->category->slug)->toBe('medicine')
        ->and($offer->status->value)->toBe('draft');
});

it('saves each field when the person leaves it, and audits it', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $offer = $this->offer($partner, [], 'draft');

    Livewire::test(BuildOffer::class, ['record' => $offer->ulid])
        ->set('data.title_en', '20% off everything')
        ->set('data.discount_percent', '20')
        ->set('data.min_spend_naira', '5,000')
        ->set('data.starts_at', '2027-02-01T09:00')
        ->set('data.limit_count', '2')
        ->assertHasNoErrors();

    $offer->refresh();
    expect($offer->title())->toBe('20% off everything')
        ->and($offer->discount_bps)->toBe(2000)
        ->and($offer->min_spend_kobo)->toBe(500000)
        ->and($offer->starts_at?->setTimezone('Africa/Lagos')->format('Y-m-d H:i'))->toBe('2027-02-01 09:00')
        ->and($offer->limits)->toBe(['per_member' => ['count' => 2, 'period' => 'ever']])
        ->and(AuditEntry::query()->where('action', 'offers.offer.updated')->pluck('meta')->map(fn ($m) => $m['fields'][0])->all())
        ->toBe(['title', 'discount_bps', 'min_spend_kobo', 'starts_at', 'limits']);
});

it('blocks Send while a guardrail error remains, with the message by the field', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $offer = $this->offer($partner, ['discount_bps' => 300], 'draft');

    Livewire::test(BuildOffer::class, ['record' => $offer->ulid])
        ->assertSee('The discount must be at least 5%.')
        ->call('send')
        ->assertHasErrors(['data.discount_bps']);

    expect($offer->refresh()->status->value)->toBe('draft');
});

it('shows the member price type as not available yet and refuses it', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $offer = $this->offer($partner, [], 'draft');

    Livewire::test(BuildOffer::class, ['record' => $offer->ulid])->assertSee('Available when in-app sales start');
    expect(fn () => app(SaveOfferField::class)->handle($owner, $offer, 'type', 'member_price'))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('gives 404 for another partner\'s deal', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $theirs = $this->offer($this->livePartner(), [], 'draft');

    $this->get(OfferResource::getUrl('build', ['record' => $theirs], panel: 'partner', tenant: $partner))->assertNotFound();
});

it('refuses people without offers.deals.manage', function (string $role) {
    $partner = $this->livePartner();
    $this->actingAs($this->partnerUser($partner, $role));

    $this->get(OfferResource::getUrl('index', panel: 'partner', tenant: $partner))->assertForbidden();
})->with([PartnerRoles::CASHIER, PartnerRoles::FINANCE]);

it('keeps the deal out of the Livewire snapshot', function () {
    $partner = $this->livePartner();
    $this->asPartnerUser($partner);
    $offer = $this->offer($partner, ['review_note' => 'Reviewer note kept private'], 'draft');

    $snapshot = json_encode(Livewire::test(BuildOffer::class, ['record' => $offer->ulid])->snapshot);

    // Only the inputs the page shows travel in the snapshot: never the code salt or other columns.
    expect($snapshot)->not->toContain($offer->code_salt)->not->toContain('Reviewer note kept private')->not->toContain('created_by');
});
