<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Carbon\CarbonImmutable;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Models\Offer;

/**
 * What a deal may cost the partner in a month (S5.11, PTR-05, PARTNERS §6):
 * the discount per use (a percentage of the average bill, capped by the most
 * off and nothing under the minimum spend; an amount; or the normal price less
 * the member price), times the members who use it, plus a fee per use, and
 * what those members spend. Integers only, rounded half up once at the end.
 */
final readonly class CostEstimator
{
    /** Bills a category needs before its average is trusted. */
    public const int CATEGORY_MIN_BILLS = 20;

    public const int CATEGORY_DAYS = 90;

    public function __construct(private RedemptionStats $stats) {}

    public function estimate(Offer|OfferDraft $deal, int $members, int $avgSpendKobo): Estimate
    {
        $draft = $deal instanceof Offer ? OfferDraft::fromOffer($deal) : $deal;
        $members = max(0, $members);
        $avg = max(0, $avgSpendKobo);

        [$cost, $perUse] = match ($draft->discountType) {
            DiscountType::Percent => self::percent($draft, $members, $avg),
            DiscountType::Amount => [$members * (int) $draft->discountKobo, (int) $draft->discountKobo],
            DiscountType::FixedPrice => [$members * max(0, (int) $draft->normalPriceKobo - (int) $draft->discountKobo), max(0, (int) $draft->normalPriceKobo - (int) $draft->discountKobo)],
            DiscountType::Freebie => [0, 0],
        };
        if ($draft->minSpendKobo !== null && $avg < $draft->minSpendKobo) {
            [$cost, $perUse] = [0, 0];
        }
        $fee = setting('offers.estimator.fee_per_redemption_kobo');

        return new Estimate($members, $avg, $perUse, $cost, $members * (is_int($fee) ? $fee : 0), $members * $avg);
    }

    /**
     * The average bill to assume: the one the partner typed for the deal, else the category's over the last 90 days
     * when it has at least 20 bills, else offers.estimator.avg_spend_kobo.
     */
    public function averageSpend(Offer|OfferDraft $deal): int
    {
        $draft = $deal instanceof Offer ? OfferDraft::fromOffer($deal) : $deal;
        if ($draft->estimateSpendKobo !== null && $draft->estimateSpendKobo > 0) {
            return $draft->estimateSpendKobo;
        }
        if ($draft->categoryTermId !== null) {
            $bills = $this->stats->categoryBills($draft->categoryTermId, CarbonImmutable::now()->subDays(self::CATEGORY_DAYS));
            if ($bills['count'] >= self::CATEGORY_MIN_BILLS && $bills['average_kobo'] > 0) {
                return $bills['average_kobo'];
            }
        }
        $default = setting('offers.estimator.avg_spend_kobo');

        return is_int($default) ? $default : 0;
    }

    /**
     * @return array{0: int, 1: int} monthly cost and cost per use
     */
    private static function percent(OfferDraft $draft, int $members, int $avg): array
    {
        $bps = (int) $draft->discountBps;
        $perUse = intdiv($avg * $bps + 5000, 10000);
        if ($draft->maxDiscountKobo !== null && $avg * $bps > $draft->maxDiscountKobo * 10000) {
            return [$members * $draft->maxDiscountKobo, $draft->maxDiscountKobo];
        }

        return [intdiv($members * $avg * $bps + 5000, 10000), $perUse];
    }
}
