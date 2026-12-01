<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Which agreement a version belongs to (S4.22, ADR-042). M4 writes partner
 * agreements only; the table allows the others so later slices can move the
 * union agreement and add member terms and the privacy notice.
 */
enum AgreementType: string
{
    case Partner = 'partner';
    case Union = 'union';
    case MemberTerms = 'member_terms';
    case Privacy = 'privacy';

    /** The types staff can write in M4. */
    public const array OFFERED = [self::Partner];

    public function label(): string
    {
        return (string) __('partners.agreements.types.'.$this->value);
    }
}
