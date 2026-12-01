<?php

declare(strict_types=1);

namespace Modules\Members\Settings\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * Inactive accounts (S3.21): the months before removal must be more than the
 * months before the warning. Checked against the other setting's current
 * platform value when either is saved.
 */
final readonly class MonthsOrder implements ValidationRule
{
    public const string WARN = 'members.privacy.inactive_warn_months';

    public const string DELETE = 'members.privacy.inactive_delete_months';

    /**
     * @param  bool  $afterOther  true: the value must be more than the other setting; false: less
     */
    public function __construct(private string $other, private bool $afterOther) {}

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
        if ($this->afterOther && $value <= $other) {
            $fail('members.settings.errors.delete_after_warn')->translate(['months' => $other]);
        } elseif (! $this->afterOther && $value >= $other) {
            $fail('members.settings.errors.warn_before_delete')->translate(['months' => $other]);
        }
    }
}
