<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\View\DealView;
use Modules\Partners\Contracts\PartnerDeals;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The reviewer workspace's "First deals" (S5.13, ADR-044): the partner's deals
 * in review, scheduled or live, as members will see them in a list.
 */
final class OffersPartnerDeals implements PartnerDeals
{
    public function firstDealsPreview(Partner $partner): ?Htmlable
    {
        $offers = Offer::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->whereIn('status', [OfferStatus::InReview->value, OfferStatus::Scheduled->value, OfferStatus::Live->value])
            ->with('partner')->orderBy('id')->limit(5)->get();
        if ($offers->isEmpty()) {
            return null;
        }

        return new HtmlString(view('offers::panels.admin.first-deals', [
            'deals' => $offers->map(fn (Offer $offer): DealView => DealView::for($offer))->all(),
        ])->render());
    }
}
