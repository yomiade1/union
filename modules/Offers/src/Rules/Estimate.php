<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

/**
 * What a deal may cost the partner in a month (S5.11, PTR-05), all in kobo.
 */
final readonly class Estimate
{
    public function __construct(
        public int $members,
        public int $avgSpendKobo,
        public int $perUseKobo,
        public int $costKobo,
        public int $feesKobo,
        public int $memberSpendKobo,
    ) {}

    /**
     * The sentence the builder shows.
     */
    public function text(): string
    {
        $line = (string) __('offers.estimate.line', [
            'members' => number_format($this->members),
            'spend' => money($this->avgSpendKobo)->format(),
            'cost' => money($this->costKobo)->format(),
            'fees' => money($this->feesKobo)->format(),
            'member_spend' => money($this->memberSpendKobo)->format(),
        ]);

        return $this->feesKobo === 0 ? $line.' '.__('offers.estimate.no_fees') : $line;
    }
}
