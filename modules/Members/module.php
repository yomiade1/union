<?php

declare(strict_types=1);

use Modules\Members\MembersServiceProvider;

return [
    'name' => 'Members',
    'label' => 'members.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity', 'Messaging', 'Orgs'],
    // The member app shell: welcome, the five tabs (M3 fills them).
    'can_disable' => false,
    'providers' => [MembersServiceProvider::class],
    'routes' => ['web' => 'routes/web.php'],
    'permissions' => [],
    'notifications' => ['members.union_suggested'],
    'help_keys' => [
        'members.welcome', 'members.home', 'members.deals', 'members.card', 'members.wallet', 'members.me',
        'members.join.union',
    ],
];
