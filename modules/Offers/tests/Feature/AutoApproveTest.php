<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Offers\Actions\SendOfferForReview;

beforeEach(function () {
    Notification::fake();
});

it('puts a trusted partner\'s deal with no warnings live without review', function () {
    $partner = $this->livePartner(['tier' => 'trusted']);
    $offer = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions']], 'draft');

    app(SendOfferForReview::class)->handle($this->partnerUser($partner), $offer);

    expect($offer->refresh()->status->value)->toBe('live')
        ->and(AuditEntry::query()->where('action', 'offers.offer.approved')->sole()->meta['method'])->toBe('auto');
});

it('sends a trusted partner\'s deal with a warning for review', function () {
    $partner = $this->livePartner(['tier' => 'trusted']);
    $offer = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions'], 'discount_bps' => 6000], 'draft');

    app(SendOfferForReview::class)->handle($this->partnerUser($partner), $offer);

    expect($offer->refresh()->status->value)->toBe('in_review');
});

it('sends every deal for review when the setting is off', function () {
    app(UpdateSetting::class)->handle('system', 'offers.auto_approve_trusted', false);
    $partner = $this->livePartner(['tier' => 'trusted']);
    $offer = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions']], 'draft');

    app(SendOfferForReview::class)->handle($this->partnerUser($partner), $offer);

    expect($offer->refresh()->status->value)->toBe('in_review');
});
