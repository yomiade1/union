<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Modules\Identity\Events\NewDeviceSignedIn;
use Modules\Identity\IdentityServiceProvider;
use Modules\Identity\Jobs\PurgeSignInCodes;
use Modules\Identity\Listeners\RecordFailedSignIn;
use Modules\Identity\Listeners\RecordSignIn;
use Modules\Identity\Listeners\SendNewDeviceNotice;
use Modules\Identity\Panels\Admin\Resources\RoleResource;
use Modules\Identity\Panels\Admin\Resources\StaffResource;
use Modules\Identity\Settings\Schema;

return [
    'name' => 'Identity',
    'label' => 'identity.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Messaging'],
    'can_disable' => false,
    'providers' => [IdentityServiceProvider::class],
    'routes' => ['web' => 'routes/web.php'],
    'panels' => ['admin' => [StaffResource::class, RoleResource::class]],
    'settings' => Schema::class,
    'permissions' => [
        'identity.staff.view',
        'identity.staff.manage',
        'identity.roles.manage',
        'identity.sessions.manage',
    ],
    'notifications' => ['identity.staff.invited', 'identity.signin.locked', 'identity.code', 'identity.new_device', 'identity.email_code'],
    'schedule' => [
        ['job' => PurgeSignInCodes::class, 'cron' => '15 * * * *'],
    ],
    'events' => [
        Login::class => [RecordSignIn::class],
        Failed::class => [RecordFailedSignIn::class],
        NewDeviceSignedIn::class => [SendNewDeviceNotice::class],
    ],
    'help_keys' => [
        'identity.invitation.accept', 'identity.signin.form', 'identity.admin.staff', 'identity.admin.roles',
        'identity.sign_in.phone', 'identity.sign_in.code', 'identity.security.devices', 'identity.security.pin', 'identity.unlock',
    ],
];
