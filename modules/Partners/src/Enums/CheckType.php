<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Identity checks a `check` requirement runs through the driver (S4.08, S4.14, ADR-040).
 */
enum CheckType: string
{
    case Cac = 'cac';
    case Tin = 'tin';
    case BankAccount = 'bank_account';
    case Nin = 'nin';

    public function label(): string
    {
        return (string) __('partners.admin.requirements.checks.'.$this->value);
    }
}
