<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Modules\Identity\IdentityServiceProvider;
use Modules\Identity\Listeners\RecordFailedSignIn;
use Modules\Identity\Listeners\RecordSignIn;
use Modules\Identity\Settings\Schema;

return [
    'name' => 'Identity',
    'label' => 'identity.module.label',
    'version' => '0.1.0',
    'requires' => ['Core'],
    'can_disable' => false,
    'providers' => [IdentityServiceProvider::class],
    'routes' => ['web' => 'routes/web.php'],
    'settings' => Schema::class,
    'permissions' => [
        'identity.staff.view',
        'identity.staff.manage',
        'identity.roles.manage',
        'identity.sessions.manage',
    ],
    'notifications' => ['identity.staff.invited', 'identity.signin.locked'],
    'events' => [
        Login::class => [RecordSignIn::class],
        Failed::class => [RecordFailedSignIn::class],
    ],
    'help_keys' => ['identity.invitation.accept'],
];
