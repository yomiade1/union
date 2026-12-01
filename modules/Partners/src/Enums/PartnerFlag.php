<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Risk flags a reviewer sees (M5). Set only with FlagPartner.
 */
enum PartnerFlag: string
{
    case DuplicatePhone = 'duplicate_phone';
    case DuplicateName = 'duplicate_name';
    case DuplicateCac = 'duplicate_cac';
    case RestrictedWords = 'restricted_words';
    case NameMismatch = 'name_mismatch';
    case CacCorrected = 'cac_corrected';
    case NewBusiness = 'new_business';
    case ChecksNotFound = 'checks_not_found';

    public function label(): string
    {
        return (string) __('partners.flags.'.$this->value);
    }
}
