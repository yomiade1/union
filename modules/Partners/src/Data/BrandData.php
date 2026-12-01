<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * What a partner types for one of its brands (S4.18): the name, a description
 * per locale (English first) and the partner_category term ids. Checked by
 * SaveBrand.
 */
final readonly class BrandData
{
    /**
     * @param  array<string, string|null>  $description  locale => text
     * @param  list<int>  $categories  partner_category term ids
     */
    public function __construct(
        public string $name,
        public array $description = [],
        public array $categories = [],
    ) {}
}
