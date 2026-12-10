<?php

declare(strict_types=1);

namespace Modules\Offers\Enums;

/**
 * Where a deal is in its life (S5.10, PARTNERS §11).
 */
enum OfferStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Paused = 'paused';
    case Ended = 'ended';
    case Rejected = 'rejected';

    public function label(): string
    {
        return (string) __('offers.status.'.$this->value);
    }
}
