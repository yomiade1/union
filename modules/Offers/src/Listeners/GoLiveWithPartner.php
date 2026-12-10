<?php

declare(strict_types=1);

namespace Modules\Offers\Listeners;

use Modules\Identity\Models\User;
use Modules\Offers\Actions\DecideOffer;
use Modules\Offers\Actions\PublishOffer;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Events\PartnerWentLive;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A partner was approved (S5.14, PARTNERS §5 Stage 5 "partner and first deals
 * go live"): its deals held with the application are published by the
 * reviewer who approved the partner. Drafts never sent stay drafts.
 */
final readonly class GoLiveWithPartner
{
    public function __construct(private PublishOffer $publish) {}

    public function handle(PartnerWentLive $event): void
    {
        $partner = Partner::query()->withoutGlobalScopes()->find($event->partnerId);
        if (! $partner instanceof Partner) {
            return;
        }
        $reviewerId = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)
            ->where('decision', ReviewDecision::Approved->value)->latest('id')->value('decided_by');
        $reviewer = is_int($reviewerId) ? User::query()->find($reviewerId) : null;

        $offers = Offer::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('status', OfferStatus::InReview->value)->whereRaw("coalesce((meta->>'with_application')::boolean, false)")->orderBy('id')->get();
        foreach ($offers as $offer) {
            $this->publish->handle($offer, $reviewer ?? 'system');
            DecideOffer::tell($partner, $offer, $offer->status === OfferStatus::Scheduled ? 'scheduled' : 'live');
        }
    }
}
