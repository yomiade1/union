<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\Guardrails;

/**
 * Approves a deal in review (S5.14, PTR-05): offers.offers.review; the partner
 * must be live (a new partner's first deals go live with it, GoLiveWithPartner);
 * the guardrails are checked again; then PublishOffer (live now or scheduled).
 * Audit offers.offer.approved; OfferDecided to the people who manage deals.
 */
final readonly class ApproveOffer
{
    public function __construct(private PublishOffer $publish, private Guardrails $guardrails, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $staff, Offer $offer): void
    {
        $partner = DecideOffer::check($staff, $offer);
        if (! $partner->isLive()) {
            throw ValidationException::withMessages(['offer' => __('offers.admin.errors.partner_not_live')]);
        }
        $result = $this->guardrails->check(OfferDraft::fromOffer($offer), $partner);
        if (! $result->passes()) {
            throw ValidationException::withMessages(['offer' => $result->errors[0]->message]);
        }

        $this->publish->handle($offer, $staff);
        $this->audit->by($staff)->record(OffersAuditAction::OFFER_APPROVED, $offer, after: ['status' => $offer->status->value], meta: [
            'partner' => $partner->ulid,
            'offer' => $offer->ulid,
            'version' => $offer->version,
        ]);
        DecideOffer::tell($partner, $offer, $offer->status === OfferStatus::Scheduled ? 'scheduled' : 'live');
    }
}
