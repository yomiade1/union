<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Offers\Actions\ApproveOffer;
use Modules\Offers\Actions\RejectOffer;
use Modules\Offers\Actions\ReturnOffer;
use Modules\Offers\Models\OfferVersion;
use Modules\Offers\Notifications\OfferDecided;
use Modules\Offers\Panels\Admin\Resources\OfferResource;
use Modules\Offers\Panels\Admin\Resources\OfferResource\Pages\ViewOffer;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\BuildOffer;

const DEAL_REVIEWER = ['core.admin.access', 'offers.offers.view', 'offers.offers.review'];

beforeEach(function () {
    Notification::fake();
});

it('approves a deal live now, or scheduled for its start', function () {
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner);
    // Medicine deals must say what is not included (guardrails, S5.11).
    $now = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions']], 'in_review');
    $later = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions'], 'starts_at' => now()->addDays(3)], 'in_review');
    $this->asStaff(DEAL_REVIEWER);

    Livewire::test(ViewOffer::class, ['record' => $now->ulid])->callAction('approve')->assertRedirect();
    app(ApproveOffer::class)->handle(auth()->user(), $later);

    expect($now->refresh()->status->value)->toBe('live')->and($now->went_live_at)->not->toBeNull()->and($now->version)->toBe(1)
        ->and($later->refresh()->status->value)->toBe('scheduled')
        ->and(OfferVersion::query()->withoutGlobalScopes()->where('offer_id', $now->id)->sole()->status)->toBe('current');
    Notification::assertSentTo($owner, OfferDecided::class, fn (OfferDecided $n): bool => $n->decision === 'live');
    expect(AuditEntry::query()->where('action', 'offers.offer.approved')->count())->toBe(2);
});

it('refuses to approve a deal of a partner that is not live', function () {
    $partner = $this->submittedPartner();
    $offer = $this->offer($partner, [], 'in_review');

    expect(fn () => app(ApproveOffer::class)->handle($this->asStaff(DEAL_REVIEWER), $offer))
        ->toThrow(ValidationException::class, 'Approve the partner first; its first deals go live with it.');
});

it('sends a deal back with a note the partner sees in the builder, and rejects', function () {
    $partner = $this->livePartner();
    $offer = $this->offer($partner, [], 'in_review');
    $staff = $this->asStaff(DEAL_REVIEWER);

    expect(fn () => app(ReturnOffer::class)->handle($staff, $offer, 'no'))->toThrow(ValidationException::class);
    app(ReturnOffer::class)->handle($staff, $offer, 'Say which medicines are left out.');
    expect($offer->refresh()->status->value)->toBe('changes_requested');

    $this->asPartnerUser($partner);
    Livewire::test(BuildOffer::class, ['record' => $offer->ulid])->assertSee('Our note: Say which medicines are left out.');

    $other = $this->offer($partner, [], 'in_review');
    app(RejectOffer::class)->handle($staff, $other, 'We do not list deals like this.');
    expect($other->refresh()->status->value)->toBe('rejected')
        ->and(json_encode(AuditEntry::query()->where('action', 'like', 'offers.offer.%')->get()->toArray()))->not->toContain('medicines are left out');
});

it('refuses staff without offers.offers.review', function () {
    $offer = $this->offer($this->livePartner(), [], 'in_review');

    expect(fn () => app(ApproveOffer::class)->handle($this->asStaff(['core.admin.access', 'offers.offers.view']), $offer))
        ->toThrow(AuthorizationException::class);
    $this->asStaff(['core.admin.access']);
    $this->get(OfferResource::getUrl('index'))->assertForbidden();
});

it('lists deals to review in a few queries', function () {
    $partner = $this->livePartner();
    foreach (range(1, 8) as $i) {
        $this->offer($partner, ['title' => ['en' => "Deal {$i}"], 'sent_at' => now()->subHours($i)], 'in_review');
    }
    $this->asStaff(DEAL_REVIEWER);
    $this->get(OfferResource::getUrl('index'))->assertOk();

    $this->assertQueryCountBelow(12, fn () => $this->get(OfferResource::getUrl('index'))->assertOk()->assertSee('Deal 8'));
});
