<?php

declare(strict_types=1);

namespace Modules\Orgs\Enums;

/**
 * Levels of the organisation tree (ORG-01, ADR-027). Federations sit in the
 * tree but hold no settings; unions, councils and branches are settings levels.
 */
enum OrganisationType: string
{
    case Federation = 'federation';
    case Union = 'union';
    case Council = 'council';
    case Branch = 'branch';

    /**
     * The types that can hold this one; null means the top of the tree.
     *
     * @return list<self|null>
     */
    public function allowedParents(): array
    {
        return match ($this) {
            self::Federation => [null],
            self::Union => [null, self::Federation],
            self::Council => [self::Union, self::Council],
            self::Branch => [self::Union, self::Council],
        };
    }

    public function canHaveParent(?self $parent): bool
    {
        return in_array($parent, $this->allowedParents(), true);
    }

    /**
     * The types that a $parent of this type can hold.
     *
     * @return list<self>
     */
    public static function childrenOf(?self $parent): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->canHaveParent($parent)));
    }

    public function label(): string
    {
        return (string) __('orgs.types.'.$this->value);
    }
}
