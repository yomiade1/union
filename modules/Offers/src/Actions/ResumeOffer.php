<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;

/**
 * Resumes a paused deal (S5.12).
 */
final readonly class ResumeOffer extends ChangeOfferStatus
{
    protected function from(): array
    {
        return [OfferStatus::Paused];
    }

    protected function to(): OfferStatus
    {
        return OfferStatus::Live;
    }

    protected function action(): string
    {
        return OffersAuditAction::OFFER_RESUMED;
    }
}
