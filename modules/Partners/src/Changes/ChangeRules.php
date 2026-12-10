<?php

declare(strict_types=1);

namespace Modules\Partners\Changes;

use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Which changes of a live partner wait for staff (S5.07, PARTNERS §11,
 * ADR-047): the business fields in partners.changes.review_fields, and a
 * location in a state where the partner has no open location while
 * partners.changes.review_new_state is on. Before going live every change
 * saves at once, as in M4.
 */
final class ChangeRules
{
    /** The names partners.changes.review_fields may hold. */
    public const array FIELDS = ['legal_name', 'trading_name', 'cac', 'tax_number', 'type', 'category', 'owner_name'];

    /** The default list (legal name, CAC, partner type: PARTNERS §11). */
    public const array DEFAULT_FIELDS = ['legal_name', 'cac', 'type'];

    /**
     * Whether a change of $field (a FIELDS name) by $partner needs a change request now.
     */
    public static function needsReview(Partner $partner, string $field): bool
    {
        if (! $partner->isLive()) {
            return false;
        }
        // Type and category have no partner-side input: only a staff-approved request changes them.
        if (in_array($field, ['type', 'category'], true)) {
            return true;
        }

        return in_array($field, self::reviewFields(), true);
    }

    /**
     * Whether a location of a live partner in $state needs a change request ($except: the location being saved).
     */
    public static function newState(Partner $partner, string $state, ?PartnerLocation $except = null): bool
    {
        if (! $partner->isLive() || setting('partners.changes.review_new_state') === false) {
            return false;
        }

        return ! PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('status', LocationStatus::Active->value)
            ->where('state', $state)->whereKeyNot($except->id ?? 0)->exists();
    }

    /**
     * The change-rule name of a business field a field task saves.
     */
    public static function nameOf(PartnerField $field): string
    {
        return match ($field) {
            PartnerField::CacNo => 'cac',
            PartnerField::Tin => 'tax_number',
            default => $field->value,
        };
    }

    /**
     * @return list<string>
     */
    public static function reviewFields(): array
    {
        $fields = setting('partners.changes.review_fields');

        return is_array($fields) ? array_values(array_filter($fields, 'is_string')) : self::DEFAULT_FIELDS;
    }
}
