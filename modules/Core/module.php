<?php

declare(strict_types=1);

use Modules\Core\CoreServiceProvider;

return [
    'name' => 'Core',
    'label' => 'core.module.label',
    'version' => '0.1.0',
    'requires' => [],
    'can_disable' => false,
    'providers' => [CoreServiceProvider::class],
    'permissions' => [],
    'help_keys' => ['core.admin.dashboard'],
];
