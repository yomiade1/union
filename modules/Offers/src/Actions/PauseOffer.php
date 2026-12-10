<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;

/**
 * Pauses a live deal (S5.12): members no longer see or use it until it is resumed.
 */
final readonly class PauseOffer extends ChangeOfferStatus
{
    protected function from(): array
    {
        return [OfferStatus::Live];
    }

    protected function to(): OfferStatus
    {
        return OfferStatus::Paused;
    }

    protected function action(): string
    {
        return OffersAuditAction::OFFER_PAUSED;
    }
}
