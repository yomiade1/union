<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where a bank account stands (S4.17, ADR-043): pending (the name could not be
 * checked yet; a bank letter is needed), verified (the name matches), review
 * (close, or a bank letter: a person checks it), failed (the name does not
 * match, or the account was not found) and replaced (a newer account took
 * its place). Pending, verified and review are current: one per owner.
 */
enum BankAccountStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Review = 'review';
    case Failed = 'failed';
    case Replaced = 'replaced';

    /** @var list<string> */
    public const array CURRENT = ['pending', 'verified', 'review'];

    public function label(): string
    {
        return (string) __('partners.bank.status.'.$this->value);
    }

    public function isCurrent(): bool
    {
        return in_array($this->value, self::CURRENT, true);
    }
}
