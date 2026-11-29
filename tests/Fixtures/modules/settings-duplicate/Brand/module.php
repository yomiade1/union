<?php

declare(strict_types=1);

use Tests\Fixtures\Settings\BrandNameSchema;

return [
    'name' => 'Brand',
    'label' => 'brand.module.label',
    'version' => '1.0.0',
    'settings' => BrandNameSchema::class,
];
