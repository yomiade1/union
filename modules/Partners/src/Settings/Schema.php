<?php

declare(strict_types=1);

namespace Modules\Partners\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;
use Modules\Partners\Support\PartnerTerms;

/**
 * Partners settings (CONFIGURATION §14). Platform scope only: partners are not
 * in the organisation tree. Groups partners.apply, partners.portal,
 * partners.requirements, partners.documents, partners.checks,
 * partners.locations and partners.agreements are filled by the M4 slices that
 * use them.
 */
final class Schema implements SettingsSchema
{
    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        return [
            // Categories refused at apply, with nothing stored (S4.05, PARTNERS §5).
            self::make('partners.apply.restricted_categories', 'partners.apply')->type(SettingType::MultiSelect)
                ->options(PartnerTerms::CATEGORIES)->default(['betting', 'lending', 'alcohol']),
            // Words that flag a business name for review (restricted_words); never refused.
            self::make('partners.apply.restricted_words', 'partners.apply')->type(SettingType::List)
                ->default(['bet', 'casino', 'loan shark'])->itemRules(['min:2', 'max:40']),
            // Every partner portal user sets up an authenticator app before using the portal (S4.04, ADR-038).
            self::make('partners.portal.mfa_required', 'partners.portal')->type(SettingType::Boolean)->default(true),
        ];
    }

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('partners.settings.'.str_replace('.', '_', $key))
            ->permission('partners.settings.manage');
    }
}
