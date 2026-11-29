<?php

declare(strict_types=1);

use Modules\Orgs\OrgsServiceProvider;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;

return [
    'name' => 'Orgs',
    'label' => 'orgs.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity'],
    // Organisations are setting levels and scope everything union-side.
    'can_disable' => false,
    'providers' => [OrgsServiceProvider::class],
    'panels' => ['admin' => [OrganisationResource::class]],
    'permissions' => [
        'orgs.organisations.view',
        'orgs.organisations.manage',
    ],
    'help_keys' => ['orgs.admin.organisations', 'orgs.admin.organisation_settings'],
];
