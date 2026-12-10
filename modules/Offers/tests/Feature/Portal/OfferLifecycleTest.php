<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Core\Audit\AuditEntry;
use Modules\Offers\Actions\DuplicateOffer;
use Modules\Offers\Actions\EndOffer;
use Modules\Offers\Actions\PauseOffer;
use Modules\Offers\Actions\ResumeOffer;
use Modules\Offers\Actions\SaveOfferField;
use Modules\Offers\Actions\SendOfferForReview;
use Modules\Offers\Events\OfferStopped;
use Modules\Partners\Models\PartnerLocation;

it('sends, pauses, resumes, ends and copies a deal', function () {
    Event::fake([OfferStopped::class]);
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner);
    $draft = $this->offer($partner, ['title' => ['en' => '15% off medicines'], 'exclusions' => ['en' => 'Prescriptions']], 'draft');

    app(SendOfferForReview::class)->handle($owner, $draft);
    expect($draft->refresh()->status->value)->toBe('in_review')->and($draft->sent_at)->not->toBeNull()
        ->and($draft->meta['with_application'])->toBeFalse();

    $live = $this->offer($partner);
    app(PauseOffer::class)->handle($owner, $live);
    expect($live->status->value)->toBe('paused');
    app(ResumeOffer::class)->handle($owner, $live);
    expect($live->status->value)->toBe('live');
    app(EndOffer::class)->handle($owner, $live);
    expect($live->status->value)->toBe('ended')->and($live->ended_at)->not->toBeNull();
    Event::assertDispatchedTimes(OfferStopped::class, 2);

    $live->chosenLocations()->attach(PartnerLocation::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->value('id'));
    $copy = app(DuplicateOffer::class)->handle($owner, $live);
    expect($copy->status->value)->toBe('draft')
        ->and($copy->title())->toBe('Copy of 15% off medicines')
        ->and($copy->code_salt)->not->toBe($live->code_salt)
        ->and($copy->chosenLocations()->count())->toBe(1);
});

it('does not edit a live deal here', function () {
    $partner = $this->livePartner();
    $live = $this->offer($partner);

    expect(fn () => app(SaveOfferField::class)->handle($this->partnerUser($partner), $live, 'title', ['en' => 'Better']))->toThrow(LogicException::class);
});

it('audits with allowed keys only', function () {
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner);
    $live = $this->offer($partner);
    app(PauseOffer::class)->handle($owner, $live);
    app(DuplicateOffer::class)->handle($owner, $live);

    $entries = AuditEntry::query()->where('action', 'like', 'offers.offer.%')->get();
    expect($entries->pluck('action')->all())->toBe(['offers.offer.paused', 'offers.offer.duplicated']);
    foreach ($entries as $entry) {
        $keys = array_keys([...($entry->before ?? []), ...($entry->after ?? []), ...($entry->meta ?? [])]);
        expect(array_diff($keys, ['status', 'partner', 'offer', 'old', 'fields', 'type']))->toBe([]);
    }
});
