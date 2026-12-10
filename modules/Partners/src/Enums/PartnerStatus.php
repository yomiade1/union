<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where a partner is in its life (PARTNERS §5). M4 uses draft and submitted;
 * review, going live and the rest arrive in M5 and M7.
 */
enum PartnerStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Live = 'live';
    case Paused = 'paused';
    case Suspended = 'suspended';
    case Offboarded = 'offboarded';
    case Rejected = 'rejected';

    public function label(): string
    {
        return (string) __('partners.status.'.$this->value);
    }
}
