<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Models\Offer;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Offers\Support\OfferTemplates;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * Starts a draft deal from a template (S5.12, PTR-05): offers.deals.manage at
 * the partner; the primary brand, the template's title, category and saving,
 * every shop, a new code salt. Audit offers.offer.created.
 */
final readonly class CreateOffer
{
    public function __construct(private Audit $audit, private Terms $terms) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Partner $partner, string $template = OfferTemplates::BLANK): Offer
    {
        if (! PartnerAccess::allows($actor, OfferPolicy::MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $defaults = OfferTemplates::ALL[$template] ?? throw new InvalidArgumentException("Unknown deal template [{$template}].");

        $offer = new Offer;
        $offer->forceFill([
            'partner_id' => $partner->id,
            'brand_id' => PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->where('is_primary', true)->value('id'),
            'type' => 'instore_rotating',
            'category_term_id' => $this->terms->findOrFail('offer_category', $defaults['category'])->id,
            'title' => ['en' => (string) __('offers.builder.templates.'.$template, [], 'en')],
            'discount_type' => $defaults['discount_type'],
            'discount_bps' => $defaults['discount_bps'] ?? null,
            'discount_kobo' => $defaults['discount_kobo'] ?? null,
            'min_spend_kobo' => $defaults['min_spend_kobo'] ?? null,
            'status' => 'draft',
            'code_salt' => Offer::newSalt(),
            'created_by' => $actor->id,
        ])->save();

        $this->audit->by($actor)->record(OffersAuditAction::OFFER_CREATED, $offer, meta: [
            'partner' => $partner->ulid,
            'offer' => $offer->ulid,
            'type' => $template,
        ]);

        return $offer->refresh();
    }
}
