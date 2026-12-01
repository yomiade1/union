<?php

declare(strict_types=1);

namespace Modules\Members\Support;

/**
 * One row of the Me screen: an icon tile, a title, a short meta line and a link.
 */
final readonly class MenuRow
{
    public function __construct(
        public string $key,
        public string $icon,
        public string $title,
        public ?string $meta,
        public string $href,
    ) {}
}
