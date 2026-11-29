<?php

declare(strict_types=1);

namespace Modules\Members\Exceptions;

use RuntimeException;

/**
 * A payslip photo that cannot be used. `reason` is one of the constants; the
 * message is the reason too (never the file name or contents).
 */
final class PayslipRefused extends RuntimeException
{
    public const string NOT_IMAGE = 'not_image';

    public const string TOO_LARGE = 'too_large';

    public const string TOO_SMALL = 'too_small';

    public const string TOO_MANY_PIXELS = 'too_many_pixels';

    public const string UNREADABLE = 'unreadable';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
