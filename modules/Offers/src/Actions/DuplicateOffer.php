<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\Guardrails;

/**
 * Copies a deal into a new draft (S5.12): every field but the dates of its
 * life, a new code salt, and the title "Copy of …" (within 80 characters).
 * Audit offers.offer.duplicated.
 */
final readonly class DuplicateOffer
{
    /** Columns a copy starts without. */
    private const array RESET = ['id', 'ulid', 'status', 'review_note', 'code_salt', 'version', 'sent_at', 'approved_at', 'went_live_at',
        'ended_at', 'approved_by', 'created_by', 'featured_until', 'created_at', 'updated_at', 'deleted_at', 'meta'];

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Offer $offer): Offer
    {
        $partner = OfferAccess::partner($actor, $offer);

        return $this->db->transaction(function () use ($actor, $offer, $partner): Offer {
            $copy = new Offer;
            $values = array_diff_key($offer->getAttributes(), array_flip(self::RESET));
            $copy->setRawAttributes($values);
            $title = $offer->title;
            foreach ($title as $locale => $text) {
                $title[$locale] = mb_substr((string) __('offers.builder.copy_of', ['title' => $text], (string) $locale), 0, Guardrails::TITLE_MAX);
            }
            $copy->forceFill([
                'title' => $title,
                'status' => OfferStatus::Draft,
                'code_salt' => Offer::newSalt(),
                'static_code' => $offer->static_code,
                'created_by' => $actor->id,
                'meta' => [],
            ])->save();
            DB::table('offer_locations')->insertUsing(['offer_id', 'location_id'],
                DB::table('offer_locations')->where('offer_id', $offer->id)->selectRaw('?, location_id', [$copy->id]));

            $this->audit->by($actor)->record(OffersAuditAction::OFFER_DUPLICATED, $copy, meta: [
                'partner' => $partner->ulid,
                'offer' => $copy->ulid,
                'old' => $offer->ulid,
            ]);

            return $copy->refresh();
        });
    }
}
