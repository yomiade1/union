<?php

declare(strict_types=1);

namespace Modules\Offers\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;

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
        return [];
    }
}
