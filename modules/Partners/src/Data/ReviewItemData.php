<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * A review checklist item as staff typed it (S5.02). SaveReviewItem checks it.
 */
final readonly class ReviewItemData
{
    /**
     * @param  array<string, string>  $label  locale => text (`en` required)
     * @param  array<string, string>  $help  locale => text
     */
    public function __construct(
        public string $key,
        public array $label,
        public array $help,
        public int $sort,
    ) {}
}
