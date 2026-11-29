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
    'permissions' => ['core.settings.manage', 'core.brand.manage', 'core.system.manage'],
    'help_keys' => ['core.admin.dashboard'],
];
