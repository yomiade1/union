<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Which of a partner's tasks holds a business field (S5.06): the field task
 * that lists it, or for the CAC and tax numbers their check task. Null when
 * no task of the partner asks for the field.
 */
final class FieldOwners
{
    public static function of(Partner $partner, PartnerField $field): ?string
    {
        return self::in(app(RequirementResolver::class)->for($partner), $field);
    }

    /**
     * The same, from requirements already resolved for the partner.
     *
     * @param  list<ResolvedRequirement>  $requirements
     */
    public static function in(array $requirements, PartnerField $field): ?string
    {
        $check = match ($field) {
            PartnerField::CacNo => CheckType::Cac,
            PartnerField::Tin => CheckType::Tin,
            default => null,
        };

        foreach ($requirements as $requirement) {
            if ($check !== null && $requirement->type === RequirementType::Check && ($requirement->rules['check'] ?? null) === $check->value) {
                return $requirement->key;
            }
            if ($check === null && $requirement->type === RequirementType::Field) {
                $fields = is_array($requirement->rules['fields'] ?? null) ? $requirement->rules['fields'] : [];
                foreach ($fields as $entry) {
                    if (is_array($entry) && ($entry['field'] ?? null) === $field->value) {
                        return $requirement->key;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Whether the field is saved by its own check task rather than typed on a field task.
     */
    public static function byCheck(PartnerField $field): bool
    {
        return in_array($field, [PartnerField::CacNo, PartnerField::Tin], true);
    }
}
