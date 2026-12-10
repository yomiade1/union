<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Rules\CostEstimator;

uses(LazilyRefreshDatabase::class);

function costDraft(array $overrides = []): OfferDraft
{
    return new OfferDraft(...$overrides + [
        'type' => OfferType::InstoreRotating,
        'category' => 'food',
        'title' => ['en' => '15% off'],
        'discountType' => DiscountType::Percent,
        'discountBps' => 1500,
    ]);
}

it('works out the PARTNERS example: 200 members, ₦8,000 average, 15% off is ₦240,000', function () {
    $estimate = app(CostEstimator::class)->estimate(costDraft(), 200, 800000);

    expect($estimate->costKobo)->toBe(24000000)
        ->and($estimate->perUseKobo)->toBe(120000)
        ->and($estimate->memberSpendKobo)->toBe(160000000)
        ->and($estimate->feesKobo)->toBe(0)
        ->and($estimate->text())->toContain('₦240,000')->toContain('No fees during your free period.');
});

it('caps the discount per use, gives nothing under the minimum spend, and prices a member price', function () {
    $estimator = app(CostEstimator::class);

    expect($estimator->estimate(costDraft(['maxDiscountKobo' => 100000]), 200, 800000)->costKobo)->toBe(20000000)
        ->and($estimator->estimate(costDraft(['minSpendKobo' => 1000000]), 200, 800000)->costKobo)->toBe(0)
        ->and($estimator->estimate(costDraft(['discountType' => DiscountType::FixedPrice, 'discountBps' => null, 'discountKobo' => 350000, 'normalPriceKobo' => 400000]), 10, 400000)->costKobo)->toBe(500000)
        ->and($estimator->estimate(costDraft(['discountType' => DiscountType::Amount, 'discountBps' => null, 'discountKobo' => 50000]), 3, 1)->costKobo)->toBe(150000);
});

it('keeps to integers, rounding half up once at the end', function () {
    // 3 members × ₦0.07 average × 12.5% = 2.625 kobo: rounded once to 3.
    $estimate = app(CostEstimator::class)->estimate(costDraft(['discountBps' => 1250]), 3, 7);

    expect($estimate->costKobo)->toBe(3)->and($estimate->costKobo)->toBeInt()->and($estimate->perUseKobo)->toBeInt();
});
