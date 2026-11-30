<?php

declare(strict_types=1);

namespace Modules\Members\Exceptions;

use RuntimeException;

/**
 * A data request that is not recorded (S3.20): an export asked for in the last
 * day, or a fourth open correction. The reason picks the message
 * (members.privacy.refused.<reason>).
 */
final class DataRequestRefused extends RuntimeException
{
    public const string EXPORT_RECENT = 'export_recent';

    public const string TOO_MANY_OPEN = 'too_many_open';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
