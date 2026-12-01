<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use InvalidArgumentException;

/**
 * Opening or holiday hours that cannot be kept (S4.19). The reason is one of
 * the REASON_* values, so the caller can show its own line; `field` is the day
 * (mon … sun) or the holiday field (date, open, close).
 */
final class InvalidHours extends InvalidArgumentException
{
    public const string TIME = 'time';

    public const string ORDER = 'order';

    public const string SPANS = 'spans';

    public const string DAY = 'day';

    public const string DATE = 'date';

    public const string RANGE = 'range';

    public const string TAKEN = 'taken';

    public const string MAX = 'max';

    public function __construct(public readonly string $reason, public readonly string $field)
    {
        parent::__construct("Hours refused: {$reason} ({$field}).");
    }
}
