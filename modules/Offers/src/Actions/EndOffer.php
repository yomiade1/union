<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;

/**
 * Ends a deal for good (S5.12): "End this deal? Members can no longer use it."
 */
final readonly class EndOffer extends ChangeOfferStatus
{
    protected function from(): array
    {
        return [OfferStatus::Live, OfferStatus::Paused, OfferStatus::Scheduled];
    }

    protected function to(): OfferStatus
    {
        return OfferStatus::Ended;
    }

    protected function action(): string
    {
        return OffersAuditAction::OFFER_ENDED;
    }
}
