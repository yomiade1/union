<?php

declare(strict_types=1);

namespace Modules\Partners\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;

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
        return [];
    }
}
