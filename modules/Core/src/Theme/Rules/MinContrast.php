<?php

declare(strict_types=1);

namespace Modules\Core\Theme\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Core\Theme\Colour;
use Modules\Core\Theme\Contrast;

/**
 * The colour must reach the ratio against the given colour. With a list, the best
 * of the list must reach it (used for colours whose text colour is picked for them).
 */
final readonly class MinContrast implements ValidationRule
{
    /** @var list<string> */
    private array $against;

    /**
     * @param  string|list<string>  $against
     */
    public function __construct(private float $ratio, string|array $against)
    {
        $this->against = is_array($against) ? $against : [$against];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Colour::isHex($value)) {
            return;
        }

        $best = Contrast::best($value, $this->against);
        $ratio = Contrast::ratio($value, $best);
        if ($ratio < $this->ratio) {
            $fail('core.theme.errors.contrast')->translate([
                'ratio' => number_format($ratio, 2),
                'needs' => rtrim(rtrim(number_format($this->ratio, 1), '0'), '.'),
                'other' => $best,
            ]);
        }
    }
}
