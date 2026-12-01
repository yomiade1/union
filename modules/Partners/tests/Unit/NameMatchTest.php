<?php

declare(strict_types=1);

use Modules\Partners\Checks\NameMatch;
use Modules\Partners\Models\Partner;

it('treats the same business with a different suffix as a full match', function () {
    expect(NameMatch::score('Adebayo Stores Ltd', 'ADEBAYO STORES LIMITED'))->toBe(100)
        ->and(NameMatch::score('Adébayo  Stores, Nig. Ltd.', 'adebayo stores'))->toBe(100);
});

it('ignores word order', function () {
    expect(NameMatch::score('Stores Adebayo', 'Adebayo Stores'))->toBe(100)
        ->and(NameMatch::score('The GreenCross Pharmacy Ventures', 'Pharmacy GreenCross'))->toBe(100);
});

it('scores a different business below 60', function () {
    expect(NameMatch::score('Adebayo Stores Ltd', 'Chukwuemeka Pharmacy Limited'))->toBeLessThan(60)
        ->and(NameMatch::score('Mama Put Kitchen', 'Lagos Auto Spares'))->toBeLessThan(60);
});

it('scores a close spelling high but not full', function () {
    $score = NameMatch::score('Adebayo Stores', 'Adebayor Stores');

    expect($score)->toBeGreaterThanOrEqual(85)->toBeLessThan(100);
});

it('does not let names made only of suffixes match everything', function () {
    expect(NameMatch::score('Ltd', 'Adebayo Stores Ltd'))->toBe(0)
        ->and(NameMatch::score('The Company Limited', 'Enterprises Nigeria'))->toBe(0)
        ->and(NameMatch::score('', 'Adebayo Stores'))->toBe(0);
});

it('takes the better of the legal and trading names', function () {
    $partner = (new Partner)->forceFill(['legal_name' => 'Adebayo Holdings Limited', 'trading_name' => 'GreenCross Pharmacy']);

    expect(NameMatch::best('GREENCROSS PHARMACY', $partner))->toBe(100)
        ->and(NameMatch::best('ADEBAYO HOLDINGS LTD', $partner))->toBe(100)
        ->and(NameMatch::best('Unrelated Motors', $partner))->toBeLessThan(60);
});
