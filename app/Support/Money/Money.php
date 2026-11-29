<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use NumberFormatter;
use OverflowException;
use RoundingMode;

/**
 * An amount of money in the smallest unit (kobo for NGN). Integer arithmetic
 * and bcmath only: no floats anywhere.
 */
final readonly class Money
{
    private const array SYMBOLS = ['NGN' => '₦'];

    public function __construct(
        public int $kobo,
        public string $currency = 'NGN',
    ) {}

    public static function kobo(int $kobo): self
    {
        return new self($kobo);
    }

    /**
     * Whole naira as an int, or an exact decimal string with at most two decimals ("1680.50").
     */
    public static function naira(int|string $naira): self
    {
        $value = is_int($naira) ? (string) $naira : trim($naira);
        if (! is_numeric($value) || preg_match('/^-?\d+(\.\d{1,2})?$/', $value) !== 1) {
            throw new InvalidArgumentException("[{$value}] is not an amount in naira with at most two decimals.");
        }

        return new self(self::toInt(bcmul($value, '100', 0)));
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::toInt(bcadd((string) $this->kobo, (string) $other->kobo)), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::toInt(bcsub((string) $this->kobo, (string) $other->kobo)), $this->currency);
    }

    /**
     * Multiply by basis points (1,500 bps = 15%).
     */
    public function multiplyBps(int $bps, RoundingMode $mode = RoundingMode::HalfAwayFromZero): self
    {
        $exact = bcdiv(bcmul((string) $this->kobo, (string) $bps), '10000', 4);

        return new self(self::toInt(bcround($exact, 0, $mode)), $this->currency);
    }

    /**
     * Split by integer ratios. Remainder kobo go one each to the first parts, so the
     * parts always add up to this amount.
     *
     * @param  array<int, int>  $ratios
     * @return list<self>
     */
    public function allocate(array $ratios): array
    {
        $total = 0;
        foreach ($ratios as $ratio) {
            if ($ratio < 0) {
                throw new InvalidArgumentException('Ratios cannot be negative.');
            }
            $total += $ratio;
        }
        if ($total === 0) {
            throw new InvalidArgumentException('At least one ratio must be above zero.');
        }

        $sign = $this->kobo < 0 ? -1 : 1;
        $amount = abs($this->kobo);
        $ratios = array_values($ratios);
        $parts = [];
        $left = $amount;
        foreach ($ratios as $ratio) {
            $share = self::toInt(bcdiv(bcmul((string) $amount, (string) $ratio), (string) $total, 0));
            $parts[] = $share;
            $left -= $share;
        }
        // Each part lost less than one kobo, so one pass over the non-zero ratios is enough.
        foreach ($ratios as $index => $ratio) {
            if ($left === 0) {
                break;
            }
            if ($ratio > 0) {
                $parts[$index]++;
                $left--;
            }
        }

        return array_values(array_map(fn (int $kobo): self => new self($sign * $kobo, $this->currency), $parts));
    }

    public function isZero(): bool
    {
        return $this->kobo === 0;
    }

    public function isNegative(): bool
    {
        return $this->kobo < 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->kobo === $other->kobo;
    }

    /**
     * @return -1|0|1
     */
    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->kobo <=> $other->kobo;
    }

    /**
     * "₦1,680", "₦0.50", "-₦200". Kobo are shown only when not zero.
     */
    public function format(?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::DECIMAL);
        $group = $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL);
        $decimal = $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);

        $digits = ltrim((string) $this->kobo, '-');
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -2);
        $fraction = substr($digits, -2);

        $grouped = implode($group, array_reverse(array_map(strrev(...), str_split(strrev($whole), 3))));
        $text = ($this->isNegative() ? '-' : '').(self::SYMBOLS[$this->currency] ?? $this->currency.' ').$grouped;

        return $fraction === '00' ? $text : $text.$decimal.$fraction;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Currency mismatch: {$this->currency} and {$other->currency}.");
        }
    }

    /**
     * @param  numeric-string  $value  a whole number
     */
    private static function toInt(string $value): int
    {
        if (bccomp($value, (string) PHP_INT_MAX) === 1 || bccomp($value, (string) PHP_INT_MIN) === -1) {
            throw new OverflowException("[{$value}] kobo is out of range.");
        }

        return (int) $value;
    }
}
