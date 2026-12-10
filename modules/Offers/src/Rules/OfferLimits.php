<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Carbon\CarbonImmutable;
use Modules\Offers\Enums\LimitPeriod;
use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Partners\Locations\OpeningHours;

/**
 * A deal's limits (S5.11, OFR-02): uses per person over a period (each person
 * counts on their own, family members too: choice 4), uses per day across
 * everyone, uses in total, and a discount budget in kobo. Every part is
 * optional; whole numbers of 1 or more.
 */
final readonly class OfferLimits
{
    public const int MAX = 1000000;

    private function __construct(
        public ?int $perMember,
        public LimitPeriod $period,
        public ?int $perDay,
        public ?int $total,
        public ?int $budgetKobo,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input
     *
     * @throws InvalidOffer
     */
    public static function fromArray(array $input): self
    {
        $member = $input['per_member'] ?? null;
        $count = null;
        $period = LimitPeriod::Ever;
        if ($member !== null) {
            if (! is_array($member)) {
                throw new InvalidOffer('limits.per_member', 'shape');
            }
            $count = self::whole($member['count'] ?? null, 'limits.per_member');
            $period = LimitPeriod::tryFrom((string) ($member['period'] ?? '')) ?? throw new InvalidOffer('limits.per_member', 'period');
        }

        return new self(
            $count,
            $period,
            self::whole($input['per_day'] ?? null, 'limits.per_day'),
            self::whole($input['total'] ?? null, 'limits.total'),
            self::whole($input['budget_kobo'] ?? null, 'limits.budget_kobo', 1000000000000),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'per_member' => $this->perMember === null ? null : ['count' => $this->perMember, 'period' => $this->period->value],
            'per_day' => $this->perDay,
            'total' => $this->total,
            'budget_kobo' => $this->budgetKobo,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * When the per-person period started (Lagos time; weeks run Monday to Sunday), or null for "ever".
     */
    public function periodStart(CarbonImmutable $at): ?CarbonImmutable
    {
        $local = $at->setTimezone(OpeningHours::TIMEZONE);

        return match ($this->period) {
            LimitPeriod::Day => $local->startOfDay(),
            LimitPeriod::Week => $local->startOfWeek(CarbonImmutable::MONDAY),
            LimitPeriod::Month => $local->startOfMonth(),
            LimitPeriod::Ever => null,
        };
    }

    private static function whole(mixed $value, string $field, int $max = self::MAX): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw new InvalidOffer($field, 'whole');
        }
        $value = (int) $value;
        if ($value < 1 || $value > $max) {
            throw new InvalidOffer($field, 'range');
        }

        return $value;
    }
}
