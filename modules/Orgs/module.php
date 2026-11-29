<?php

declare(strict_types=1);

use Modules\Orgs\OrgsServiceProvider;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Panels\Union\Pages\Dashboard;

return [
    'name' => 'Orgs',
    'label' => 'orgs.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity'],
    // Organisations are setting levels and scope everything union-side.
    'can_disable' => false,
    'providers' => [OrgsServiceProvider::class],
    'panels' => [
        'admin' => [OrganisationResource::class],
        'union' => [Dashboard::class],
    ],
    'permissions' => [
        'orgs.organisations.view',
        'orgs.organisations.manage',
        'orgs.scope.all',
        'orgs.portal.access',
        'orgs.dashboard.view',
        'orgs.team.manage',
        'orgs.agreement.accept',
        'orgs.applications.review',
    ],
    // Permissions an organisation role (Union admin, Branch admin) may hold (ADR-028).
    'org_permissions' => [
        'orgs.portal.access',
        'orgs.dashboard.view',
        'orgs.team.manage',
        'orgs.agreement.accept',
    ],
    'help_keys' => ['orgs.admin.organisations', 'orgs.admin.organisation_settings', 'orgs.union.dashboard'],
];
