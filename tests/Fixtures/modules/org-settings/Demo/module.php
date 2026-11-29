<?php

declare(strict_types=1);

use Tests\Fixtures\Settings\OrgSettingsSchema;

return [
    'name' => 'Demo',
    'label' => 'demo.module.label',
    'version' => '1.0.0',
    'settings' => OrgSettingsSchema::class,
];
