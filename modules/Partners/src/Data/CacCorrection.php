<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

use Carbon\CarbonImmutable;

/**
 * The CAC details a partner corrected after a lookup (S4.16): checked by
 * ConfirmCacLookup, which flags the partner `cac_corrected` when they differ
 * from what the lookup found.
 */
final readonly class CacCorrection
{
    public function __construct(
        public string $legalName,
        public ?string $address,
        public ?CarbonImmutable $registeredOn,
    ) {}
}
