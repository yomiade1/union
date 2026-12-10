<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Models\Offer;

/**
 * No deal has been used yet (S5.11): every count is zero until S5.15.
 */
final class NoRedemptionsYet implements RedemptionStats
{
    public function personUses(Offer $offer, User $user, ?CarbonImmutable $since): int
    {
        return 0;
    }

    public function uses(Offer $offer, ?CarbonImmutable $since): int
    {
        return 0;
    }

    public function discountKobo(Offer $offer): int
    {
        return 0;
    }

    public function categoryBills(int $categoryTermId, CarbonImmutable $since): array
    {
        return ['count' => 0, 'average_kobo' => 0];
    }
}
