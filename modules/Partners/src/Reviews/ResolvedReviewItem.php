<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

/**
 * One review checklist item for a partner, merged across matching sets (S5.01).
 */
final readonly class ResolvedReviewItem
{
    /**
     * @param  array<string, string>  $labels  locale => text
     * @param  array<string, string>  $helps  locale => text
     */
    public function __construct(
        public string $key,
        private array $labels,
        private array $helps,
        public int $sort,
    ) {}

    /**
     * The label in the current locale (or $locale), then English, then the key.
     */
    public function label(?string $locale = null): string
    {
        return self::pick($this->labels, $locale) ?? $this->key;
    }

    public function help(?string $locale = null): string
    {
        return self::pick($this->helps, $locale) ?? '';
    }

    /**
     * @param  array<string, string>  $texts
     */
    private static function pick(array $texts, ?string $locale): ?string
    {
        foreach ([$locale ?? app()->getLocale(), 'en'] as $try) {
            if (isset($texts[$try]) && trim($texts[$try]) !== '') {
                return $texts[$try];
            }
        }

        return null;
    }
}
