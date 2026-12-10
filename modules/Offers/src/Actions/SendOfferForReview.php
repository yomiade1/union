<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Checklist\OfferTask;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\Guardrail;
use Modules\Offers\Rules\Guardrails;
use Modules\Partners\Enums\PartnerTier;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerPolicy;

/**
 * Sends a draft deal for review (S5.12, PTR-05): offers.deals.manage at the
 * partner (or the partner's own application, $withApplication, with no
 * person); guardrail errors refuse it, keyed by field. The deal becomes
 * `in_review`; a partner that is not live yet holds it with its application
 * (`meta.with_application`) and S5.14 decides both together. Audit
 * offers.offer.sent; the "Your first deal" task is refreshed.
 */
final readonly class SendOfferForReview
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private Guardrails $guardrails,
        private OfferTask $task,
        private PublishOffer $publish,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException keyed by field
     */
    public function handle(?User $actor, Offer $offer, bool $withApplication = false): void
    {
        $partner = $actor === null ? (PartnerPolicy::owner($offer->partner_id) ?? throw new LogicException('The deal has no partner.')) : OfferAccess::partner($actor, $offer);
        if (! $offer->isEditable()) {
            throw new LogicException('Only a draft deal or one that needs changes is sent.');
        }
        $result = $this->guardrails->check(OfferDraft::fromOffer($offer), $partner);
        if (! $result->passes()) {
            $messages = [];
            foreach ($result->errors as $error) {
                /** @var Guardrail $error */
                $messages[$error->field][] = $error->message;
            }
            throw ValidationException::withMessages($messages);
        }

        $this->db->transaction(function () use ($actor, $offer, $partner, $withApplication): void {
            $held = $withApplication || ! $partner->isLive();
            $offer->forceFill([
                'status' => OfferStatus::InReview,
                'sent_at' => now(),
                'meta' => [...$offer->meta, 'with_application' => $held],
            ])->save();

            $this->audit->by($actor ?? 'system')->record(OffersAuditAction::OFFER_SENT, $offer, meta: [
                'partner' => $partner->ulid,
                'offer' => $offer->ulid,
                'status' => OfferStatus::InReview->value,
            ]);
        });

        // A trusted partner's deal with no warnings goes live without review (S5.14).
        if (! $withApplication && $partner->isLive() && $partner->tier === PartnerTier::Trusted && $result->warnings === []
            && setting('offers.auto_approve_trusted') !== false) {
            $this->publish->handle($offer, 'system');
            $this->audit->by('system')->record(OffersAuditAction::OFFER_APPROVED, $offer, after: ['status' => $offer->status->value], meta: [
                'partner' => $partner->ulid,
                'offer' => $offer->ulid,
                'method' => 'auto',
            ]);
        }

        $this->task->refreshPartner($partner);
    }

    /**
     * Whether a partner's deal could be sent now (no guardrail errors).
     */
    public function passes(Offer $offer, Partner $partner): bool
    {
        return $this->guardrails->check(OfferDraft::fromOffer($offer), $partner)->passes();
    }
}
