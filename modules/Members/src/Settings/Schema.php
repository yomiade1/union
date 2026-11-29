<?php

declare(strict_types=1);

namespace Modules\Members\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Members settings (M3). Union-level values are set at the platform or by a union
 * and can be locked at the platform. Later slices add their groups here.
 */
final class Schema implements SettingsSchema
{
    public const array UNION_LEVELS = ['platform', 'union'];

    public static function definitions(): array
    {
        return [
            // Months between membership re-checks; 0 = never (S3.16).
            self::make('members.recheck_months', 'members.membership')->type(SettingType::Integer)->default(12)
                ->rules(['min:0', 'max:60'])->scopes(self::UNION_LEVELS)->lockable(),
            // Whether retired members keep member access.
            self::make('members.retired_access', 'members.membership')->type(SettingType::Boolean)->default(true)
                ->scopes(self::UNION_LEVELS)->lockable(),
            // Largest member list file a union may upload, in MB (S3.04).
            self::make('members.lists.max_upload_mb', 'members.lists')->type(SettingType::Integer)->default(10)
                ->rules(['min:1', 'max:50']),
            // Most rows a member list may have; a longer list fails (S3.04).
            self::make('members.lists.max_rows', 'members.lists')->type(SettingType::Integer)->default(200000)
                ->rules(['min:1000', 'max:1000000']),
            // Days an uploaded list file is kept after processing, then purged (S3.05).
            self::make('members.lists.file_keep_days', 'members.lists')->type(SettingType::Integer)->default(30)
                ->rules(['min:1', 'max:90']),
            // Months after a list comes into use before the union is asked for a fresh one; 0 = no reminders (S3.05).
            self::make('members.lists.reupload_months', 'members.lists')->type(SettingType::Integer)->default(6)
                ->rules(['min:0', 'max:24'])->scopes(self::UNION_LEVELS)->lockable(),
        ];
    }

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('members.settings.'.str_replace('.', '_', $key))
            ->permission('members.settings.manage');
    }
}
