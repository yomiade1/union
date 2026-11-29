<?php

declare(strict_types=1);

namespace App\Support\Settings;

/**
 * A module's settings, named in its manifest as `settings` (src/Settings/Schema.php).
 */
interface SettingsSchema
{
    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array;
}
