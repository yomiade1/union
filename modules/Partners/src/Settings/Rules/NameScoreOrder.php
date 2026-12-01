<?php

declare(strict_types=1);

namespace Modules\Partners\Settings\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * Name match scores (S4.14): the review score must be below the pass score.
 * Checked against the other setting's current platform value when either is saved.
 */
final readonly class NameScoreOrder implements ValidationRule
{
    public const string PASS = 'partners.checks.name_pass';

    public const string REVIEW = 'partners.checks.name_review';

    /**
     * @param  bool  $aboveOther  true: the value must be above the other setting; false: below
     */
    public function __construct(private string $other, private bool $aboveOther) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            return;
        }
        try {
            $other = setting($this->other);
        } catch (Throwable) {
            return;
        }
        if (! is_int($other)) {
            return;
        }

        $value = (int) $value;
        if ($this->aboveOther && $value <= $other) {
            $fail('partners.settings.errors.pass_above_review')->translate(['score' => $other]);
        } elseif (! $this->aboveOther && $value >= $other) {
            $fail('partners.settings.errors.review_below_pass')->translate(['score' => $other]);
        }
    }
}
