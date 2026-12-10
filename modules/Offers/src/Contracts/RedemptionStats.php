<?php

declare(strict_types=1);

namespace Modules\Offers\Contracts;

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Offers\Models\Offer;

/**
 * Counts the rules read from deals used (S5.11). Uses that count are
 * confirmed or claimed ones. Bound to NoRedemptionsYet (all zero) until the
 * redemptions table arrives (S5.15).
 */
interface RedemptionStats
{
    /**
     * The person's uses of the deal since a moment (null: ever).
     */
    public function personUses(Offer $offer, User $user, ?CarbonImmutable $since): int;

    /**
     * Everyone's uses of the deal since a moment (null: ever).
     */
    public function uses(Offer $offer, ?CarbonImmutable $since): int;

    /**
     * The discount given on the deal so far, in kobo.
     */
    public function discountKobo(Offer $offer): int;

    /**
     * Confirmed uses in a category since a moment that recorded a bill amount: how many, and their average in kobo.
     *
     * @return array{count: int, average_kobo: int}
     */
    public function categoryBills(int $categoryTermId, CarbonImmutable $since): array;
}
