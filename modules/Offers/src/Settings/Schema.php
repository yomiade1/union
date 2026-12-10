<?php

declare(strict_types=1);

namespace Modules\Offers\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Offers settings (CONFIGURATION §14), platform scope unless a slice says
 * union. Groups offers.codes, offers.guardrails, offers.estimator,
 * offers.deals, offers.reviews, offers.reports, offers.services and
 * offers.featured are filled by the M5 slices that use them; permission
 * offers.settings.manage.
 */
final class Schema implements SettingsSchema
{
    /** Who may change these settings. */
    public const string PERMISSION = 'offers.settings.manage';

    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        return [
            // Guardrails (S5.11, PTR-05): the smallest discount, the largest discount a same-code-for-everyone deal may
            // give (its code is not checked at the till, ADR-045), the longest a deal may run, the longest terms,
            // categories that must say what is not included, and words that send a deal to a person.
            self::make('offers.min_discount_bps', 'offers.guardrails')->type(SettingType::Integer)->default(500)->rules(['min:100', 'max:5000']),
            self::make('offers.min_discount_kobo', 'offers.guardrails')->type(SettingType::Money)->default(20000)->rules(['min:0', 'max:10000000']),
            self::make('offers.static_max_discount_bps', 'offers.guardrails')->type(SettingType::Integer)->default(1000)->rules(['min:100', 'max:10000']),
            self::make('offers.static_max_discount_kobo', 'offers.guardrails')->type(SettingType::Money)->default(50000)->rules(['min:0', 'max:10000000']),
            self::make('offers.max_days_live', 'offers.guardrails')->type(SettingType::Integer)->default(365)->rules(['min:7', 'max:730']),
            self::make('offers.guardrails.terms_max_chars', 'offers.guardrails')->type(SettingType::Integer)->default(600)->rules(['min:100', 'max:4000']),
            self::make('offers.guardrails.exclusions_categories', 'offers.guardrails')->type(SettingType::MultiSelect)
                ->options(self::CATEGORIES)->optionsFromTerms('offer_category')->default(['medicine', 'health']),
            self::make('offers.guardrails.review_words', 'offers.guardrails')->type(SettingType::List)
                ->default(['guaranteed', 'free money', 'no questions asked'])->itemRules(['min:2', 'max:40']),
            // Review (S5.14): a trusted partner's deal with no warnings goes live without review; working days promised.
            self::make('offers.auto_approve_trusted', 'offers.deals')->type(SettingType::Boolean)->default(true),
            self::make('offers.review_sla_days', 'offers.deals')->type(SettingType::Integer)->default(1)->rules(['min:1', 'max:10']),
            // The cost estimator (S5.11, PTR-05): members per month and the average bill it assumes, and the fee per use.
            self::make('offers.estimator.members', 'offers.estimator')->type(SettingType::Integer)->default(200)->rules(['min:1', 'max:100000']),
            self::make('offers.estimator.avg_spend_kobo', 'offers.estimator')->type(SettingType::Money)->default(800000)->rules(['min:100', 'max:100000000']),
            self::make('offers.estimator.fee_per_redemption_kobo', 'offers.estimator')->type(SettingType::Money)->default(0)->rules(['min:0', 'max:1000000']),
        ];
    }

    /** The deal categories (offer_category terms), for multiselect options. */
    public const array CATEGORIES = ['medicine', 'food', 'transport', 'school', 'health', 'phone_data', 'household', 'clothing', 'services', 'union_services', 'other'];

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('offers.settings.'.str_replace('.', '_', $key))
            ->permission(self::PERMISSION);
    }
}
