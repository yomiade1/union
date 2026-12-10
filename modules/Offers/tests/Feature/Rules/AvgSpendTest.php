<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\CostEstimator;

function statsWithBills(int $count, int $average): void
{
    app()->instance(RedemptionStats::class, new class($count, $average) implements RedemptionStats
    {
        public function __construct(private int $count, private int $average) {}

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
            return ['count' => $this->count, 'average_kobo' => $this->average];
        }
    });
}

function spendDraft(?int $typed): OfferDraft
{
    return new OfferDraft(type: OfferType::InstoreRotating, category: 'food', title: ['en' => 'Deal'], discountType: DiscountType::Percent,
        discountBps: 1500, estimateSpendKobo: $typed, categoryTermId: 1);
}

it('uses the bill the partner typed first', function () {
    statsWithBills(50, 500000);

    expect(app(CostEstimator::class)->averageSpend(spendDraft(1200000)))->toBe(1200000);
});

it('uses the category average only with 20 or more bills, else the setting', function () {
    statsWithBills(20, 500000);
    expect(app(CostEstimator::class)->averageSpend(spendDraft(null)))->toBe(500000);

    statsWithBills(19, 500000);
    expect(app(CostEstimator::class)->averageSpend(spendDraft(null)))->toBe(800000);
});
