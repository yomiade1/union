<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Partner tiers (PARTNERS §4). An enum, not a term, because each tier has behaviour in code (ADR-037).
 */
enum PartnerTier: string
{
    case Standard = 'standard';
    case Trusted = 'trusted';
    case Strategic = 'strategic';

    public function label(): string
    {
        return (string) __('partners.tier.'.$this->value);
    }
}
