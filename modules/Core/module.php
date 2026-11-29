<?php

declare(strict_types=1);

use Modules\Core\CoreServiceProvider;
use Modules\Core\Settings\Schema;

return [
    'name' => 'Core',
    'label' => 'core.module.label',
    'version' => '0.1.0',
    'requires' => [],
    'can_disable' => false,
    'providers' => [CoreServiceProvider::class],
    'settings' => Schema::class,
    'permissions' => [
        'core.admin.access',
        'core.settings.view',
        'core.settings.manage',
        'core.brand.manage',
        'core.theme.manage',
        'core.modules.manage',
        'core.audit.view',
        'core.flags.manage',
        'core.health.view',
        'core.system.manage',
        'core.translations.manage',
        'core.ui.view',
        'core.maintenance.manage',
    ],
    'help_keys' => ['core.admin.dashboard'],
];
