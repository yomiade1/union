<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;

/**
 * Sends a deal back for a change (S5.14): a note of 5 to 500 characters the
 * partner sees at the top of the builder; the deal can be changed and sent
 * again. RejectOffer (with $reject) ends it for good: copy it to try again.
 * Audit without the note.
 */
final readonly class ReturnOffer
{
    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $staff, Offer $offer, string $note, bool $reject = false): void
    {
        $partner = DecideOffer::check($staff, $offer);
        $note = DecideOffer::note($note);
        $status = $reject ? OfferStatus::Rejected : OfferStatus::ChangesRequested;
        $offer->forceFill(['status' => $status, 'review_note' => $note])->save();

        $this->audit->by($staff)->record($reject ? OffersAuditAction::OFFER_REJECTED : OffersAuditAction::OFFER_RETURNED, $offer,
            after: ['status' => $status->value], meta: ['partner' => $partner->ulid, 'offer' => $offer->ulid, 'note_set' => true]);
        DecideOffer::tell($partner, $offer, $reject ? 'rejected' : 'returned');
    }
}
