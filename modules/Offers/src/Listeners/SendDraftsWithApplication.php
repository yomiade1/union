<?php

declare(strict_types=1);

namespace Modules\Offers\Listeners;

use Modules\Offers\Actions\SendOfferForReview;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A partner sent itself for review (S5.12): its draft deals that pass the
 * guardrails go with the application, so the reviewer sees them together.
 * Partners knows nothing of this (ADR-044).
 */
final readonly class SendDraftsWithApplication
{
    public function __construct(private SendOfferForReview $send) {}

    public function handle(PartnerSubmitted $event): void
    {
        $partner = Partner::query()->withoutGlobalScopes()->find($event->partnerId);
        if (! $partner instanceof Partner) {
            return;
        }
        $drafts = Offer::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('status', OfferStatus::Draft->value)->orderBy('id')->get();
        foreach ($drafts as $offer) {
            if ($this->send->passes($offer, $partner)) {
                $this->send->handle(null, $offer, withApplication: true);
            }
        }
    }
}
