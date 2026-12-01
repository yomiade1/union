<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use RuntimeException;

/**
 * ImageProcessor refused an image. The reason is one of the constants and is
 * also the exception message, so callers map it to their own copy.
 */
final class UnreadableImage extends RuntimeException
{
    public const string NOT_IMAGE = 'not_image';

    public const string TOO_SMALL = 'too_small';

    public const string TOO_MANY_PIXELS = 'too_many_pixels';

    public const string UNREADABLE = 'unreadable';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
