<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * What platform staff type to set up a partner on its behalf (S4.24, PTR-13,
 * PARTNERS §14): the apply form's fields without a password, as typed.
 * Checked by CreatePartnerOnBehalf with the apply form's rules.
 */
final readonly class AssistedPartnerData
{
    public function __construct(
        public string $businessName,
        public string $type,
        public string $category,
        public string $state,
        public string|int $locations,
        public string $contactName,
        public string $phone,
        public string $email,
    ) {}
}
