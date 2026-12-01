<?php

declare(strict_types=1);

namespace Modules\Core\Media;

/**
 * An image ImageProcessor re-encoded: WebP bytes and the final size.
 */
final readonly class ProcessedImage
{
    public function __construct(
        public string $contents,
        public int $width,
        public int $height,
    ) {}
}
