<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * The checklist sections, in the order they are shown (S4.08, PARTNERS §5 Stage 2).
 */
enum RequirementGroup: string
{
    case Business = 'business';
    case Proof = 'proof';
    case Paid = 'paid';
    case Brand = 'brand';
    case Deal = 'deal';
    case Team = 'team';
    case Agreement = 'agreement';

    /**
     * The section's place on the checklist, from 0.
     */
    public function order(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function label(): string
    {
        return (string) __('partners.requirements.groups.'.$this->value);
    }
}
