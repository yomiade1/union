<?php

declare(strict_types=1);

return [
    'name' => 'Accounts',
    'label' => 'accounts.module.label',
    'version' => '1.0.0',
    'requires' => ['Ledger'],
    'routes' => ['web' => 'routes/web.php'],
];
