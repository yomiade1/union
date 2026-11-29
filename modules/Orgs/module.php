<?php

declare(strict_types=1);

use Modules\Orgs\OrgsServiceProvider;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Panels\Union\Pages\AgreementPage;
use Modules\Orgs\Panels\Union\Pages\Dashboard;
use Modules\Orgs\Panels\Union\Pages\SettingsPage;
use Modules\Orgs\Settings\Schema;

return [
    'name' => 'Orgs',
    'label' => 'orgs.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity'],
    // Organisations are setting levels and scope everything union-side.
    'can_disable' => false,
    'providers' => [OrgsServiceProvider::class],
    'routes' => ['web' => 'routes/web.php'],
    'panels' => [
        'admin' => [OrganisationResource::class, OrganisationApplicationResource::class],
        'union' => [Dashboard::class, AgreementPage::class, SettingsPage::class],
    ],
    'settings' => Schema::class,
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
    'notifications' => ['orgs.application.received', 'orgs.application.acknowledged', 'orgs.application.rejected', 'orgs.admin.invited'],
    'help_keys' => [
        'orgs.admin.organisations', 'orgs.admin.organisation_settings', 'orgs.union.dashboard',
        'orgs.apply.form', 'orgs.apply.sent', 'orgs.admin.applications', 'orgs.union.agreement', 'orgs.union.settings',
    ],
];
