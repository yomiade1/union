<?php

declare(strict_types=1);

use Modules\Messaging\MessagingServiceProvider;
use Modules\Messaging\Settings\Schema;

return [
    'name' => 'Messaging',
    'label' => 'messaging.module.label',
    'version' => '0.1.0',
    'requires' => ['Core'],
    // Members sign in with a text-message code.
    'can_disable' => false,
    'providers' => [MessagingServiceProvider::class],
    'settings' => Schema::class,
    'permissions' => [],
    'help_keys' => [],
];
