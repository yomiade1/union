<?php

declare(strict_types=1);

namespace App\Support\Phone\Rules;

use App\Support\Phone\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A valid phone number, from one of $regions (any region when empty), and a
 * mobile number when $mobileOnly. Messages: core.phone.invalid, .region, .mobile.
 */
final readonly class PhoneNumberRule implements ValidationRule
{
    /**
     * @param  list<string>  $regions
     */
    public function __construct(
        private array $regions = [PhoneNumber::DEFAULT_REGION],
        private bool $mobileOnly = true,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $phone = is_string($value) ? PhoneNumber::tryParse($value) : null;
        if ($phone === null) {
            $fail('core.phone.invalid')->translate();

            return;
        }

        if ($this->regions !== [] && ! in_array($phone->region(), $this->regions, true)) {
            $fail('core.phone.region')->translate();

            return;
        }

        if ($this->mobileOnly && ! $phone->isMobile()) {
            $fail('core.phone.mobile')->translate();
        }
    }
}
