<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Offers\View\DealView;

uses(LazilyRefreshDatabase::class);

it('writes the saving and stub per discount type', function () {
    $partner = $this->livePartner(['trading_name' => 'GreenCross Pharmacy']);

    $percent = DealView::for($this->offer($partner));
    $amount = DealView::for($this->offer($partner, ['discount_type' => 'amount', 'discount_bps' => null, 'discount_kobo' => 50000]));
    $price = DealView::for($this->offer($partner, ['discount_type' => 'fixed_price', 'discount_bps' => null, 'discount_kobo' => 350000, 'normal_price_kobo' => 400000]));

    expect([$percent->saving, $percent->stubBig, $percent->stubUnit])->toBe(['15% off', '15%', 'off'])
        ->and([$amount->saving, $amount->stubBig])->toBe(['₦500 off', '₦500'])
        ->and([$price->saving, $price->stubUnit])->toBe(['₦3,500', 'price']);
});

it('lists the facts', function () {
    $deal = DealView::for($this->offer($this->livePartner(), [
        'ends_at' => '2027-01-31 20:00:00', 'min_spend_kobo' => 500000, 'exclusions' => ['en' => 'Baby formula'],
        'limits' => ['per_member' => ['count' => 1, 'period' => 'ever']],
    ]));

    expect(array_column($deal->facts, 'value', 'label'))->toBe([
        'Ends' => '31 Jan 2027', 'Use' => 'Once', 'Smallest bill' => '₦5,000', 'Not included' => 'Baby formula',
    ]);
});

it('uses initials when there is no logo', function () {
    $deal = DealView::for($this->offer($this->livePartner(['trading_name' => 'GreenCross Pharmacy'])));

    expect($deal->logoUrl)->toBeNull()->and($deal->initials)->toBe('GP')->and($deal->hue)->toBeBetween(1, 5);
});
