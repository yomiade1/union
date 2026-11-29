<?php

declare(strict_types=1);

namespace Tests\Fixtures\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;

/**
 * Declares brand.name, which two fixture modules both claim.
 */
final class BrandNameSchema implements SettingsSchema
{
    public static function definitions(): array
    {
        return [SettingDefinition::make('brand.name')->default('Placeholder')];
    }
}
