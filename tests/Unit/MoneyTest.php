<?php

declare(strict_types=1);

use App\Support\Money\Money;

test('naira string is parsed to kobo exactly', function () {
    expect(Money::naira('1680')->kobo)->toBe(168000)
        ->and(Money::naira('1680.5')->kobo)->toBe(168050)
        ->and(Money::naira('0.05')->kobo)->toBe(5)
        ->and(Money::naira('-200')->kobo)->toBe(-20000)
        ->and(Money::naira(1680)->kobo)->toBe(168000)
        ->and(Money::kobo(50)->currency)->toBe('NGN');
});

test('naira with more than two decimals throws', function () {
    Money::naira('1.005');
})->throws(InvalidArgumentException::class);

test('naira that is not a number throws', function () {
    Money::naira('1,680');
})->throws(InvalidArgumentException::class);

test('plus and minus', function () {
    $a = Money::kobo(1000);
    $b = Money::kobo(250);

    expect($a->plus($b)->kobo)->toBe(1250)
        ->and($a->minus($b)->kobo)->toBe(750)
        ->and($b->minus($a)->kobo)->toBe(-750)
        ->and($b->minus($a)->isNegative())->toBeTrue()
        ->and($a->minus($a)->isZero())->toBeTrue();
});

test('multiplyBps rounds half up by default', function () {
    expect(Money::kobo(1010)->multiplyBps(1500)->kobo)->toBe(152)   // 151.5
        ->and(Money::kobo(1003)->multiplyBps(1500)->kobo)->toBe(150) // 150.45
        ->and(Money::kobo(-1010)->multiplyBps(1500)->kobo)->toBe(-152)
        ->and(Money::kobo(1010)->multiplyBps(1500, RoundingMode::TowardsZero)->kobo)->toBe(151)
        ->and(Money::kobo(168000)->multiplyBps(10000)->kobo)->toBe(168000);
});

test('allocate loses no kobo', function () {
    $parts = Money::kobo(100)->allocate([1, 1, 1]);

    expect(array_map(fn (Money $m): int => $m->kobo, $parts))->toBe([34, 33, 33]);

    $parts = Money::kobo(1001)->allocate([70, 30]);
    expect(array_map(fn (Money $m): int => $m->kobo, $parts))->toBe([701, 300]);

    $parts = Money::kobo(-100)->allocate([1, 1, 1]);
    expect(array_sum(array_map(fn (Money $m): int => $m->kobo, $parts)))->toBe(-100);
});

test('allocate refuses bad ratios', function () {
    Money::kobo(100)->allocate([0, 0]);
})->throws(InvalidArgumentException::class);

test('format shows kobo only when not zero', function () {
    expect(Money::naira('1680')->format())->toBe('₦1,680')
        ->and(Money::naira('0.50')->format())->toBe('₦0.50')
        ->and(Money::naira('-200')->format())->toBe('-₦200')
        ->and(Money::naira('1234567.05')->format('en'))->toBe('₦1,234,567.05')
        ->and(Money::kobo(0)->format())->toBe('₦0');
});

test('equals and compare', function () {
    expect(Money::kobo(5)->equals(Money::kobo(5)))->toBeTrue()
        ->and(Money::kobo(5)->equals(Money::kobo(6)))->toBeFalse()
        ->and(Money::kobo(5)->equals(new Money(5, 'USD')))->toBeFalse()
        ->and(Money::kobo(5)->compare(Money::kobo(6)))->toBe(-1)
        ->and(Money::kobo(6)->compare(Money::kobo(6)))->toBe(0)
        ->and(Money::kobo(7)->compare(Money::kobo(6)))->toBe(1);
});

test('currency mismatch throws', function () {
    Money::kobo(5)->plus(new Money(5, 'USD'));
})->throws(InvalidArgumentException::class);

test('currency mismatch throws on compare', function () {
    Money::kobo(5)->compare(new Money(5, 'USD'));
})->throws(InvalidArgumentException::class);
