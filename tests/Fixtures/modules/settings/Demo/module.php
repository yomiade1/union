<?php

declare(strict_types=1);

use Tests\Fixtures\Settings\DemoSchema;

return [
    'name' => 'Demo',
    'label' => 'demo.module.label',
    'version' => '1.0.0',
    'settings' => DemoSchema::class,
];
