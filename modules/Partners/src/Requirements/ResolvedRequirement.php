<?php

declare(strict_types=1);

namespace Modules\Partners\Requirements;

use Carbon\CarbonImmutable;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;

/**
 * One requirement a partner must meet, merged across the sets that match it
 * (S4.08, ADR-039): the highest-priority set's row gives everything except
 * `blocking` (true if any set's row blocks) and `createdAt` (the earliest).
 */
final readonly class ResolvedRequirement
{
    /**
     * @param  array<string, string>  $labels  locale => text
     * @param  array<string, string>  $whys  locale => text
     * @param  array<string, mixed>  $rules
     */
    public function __construct(
        public string $key,
        public int $requirementId,
        public RequirementType $type,
        public RequirementGroup $group,
        private array $labels,
        private array $whys,
        public int $minutes,
        public bool $blocking,
        public bool $waivable,
        public bool $autoPass,
        public bool $expires,
        public ?string $helpKey,
        public array $rules,
        public int $sort,
        public CarbonImmutable $createdAt,
    ) {}

    public function label(): string
    {
        return $this->text($this->labels, 'label');
    }

    public function why(): string
    {
        return $this->text($this->whys, 'why');
    }

    /**
     * The text in the current locale, then English, then the lang line.
     *
     * @param  array<string, string>  $texts
     */
    private function text(array $texts, string $part): string
    {
        foreach ([app()->getLocale(), 'en'] as $locale) {
            if (isset($texts[$locale]) && trim($texts[$locale]) !== '') {
                return $texts[$locale];
            }
        }

        $line = "partners.requirements.defaults.{$this->key}.{$part}";

        return trans()->has($line) ? (string) __($line) : ($part === 'label' ? $this->key : '');
    }
}
