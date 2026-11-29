<?php

declare(strict_types=1);

namespace Modules\Orgs\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Union applications and the union agreement (ORG-02), and the union search
 * (S3.01). Platform scope only.
 */
final class Schema implements SettingsSchema
{
    public static function definitions(): array
    {
        return [
            self::make('orgs.applications.reply_days', 'orgs.applications')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:60']),
            self::make('orgs.union_agreement.version', 'orgs.union_agreement')->type(SettingType::String)->default('draft-1')
                ->rules(['required', 'max:40']),
            // Null: the placeholder text (orgs.agreement.placeholder) is shown.
            self::make('orgs.union_agreement.summary', 'orgs.union_agreement')->type(SettingType::Text)->rules(['max:5000']),
            // pg_trgm word similarity, in hundredths, a union name must reach to be listed (UnionSearch).
            self::make('orgs.union_search.min_similarity', 'orgs.union_search')->type(SettingType::Integer)->default(30)
                ->rules(['min:10', 'max:90']),
        ];
    }

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('orgs.settings.'.str_replace('.', '_', $key))
            ->permission('orgs.organisations.manage');
    }
}
