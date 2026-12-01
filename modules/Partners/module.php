<?php

declare(strict_types=1);

use Modules\Partners\Panels\Partner\Pages\Home;
use Modules\Partners\PartnersServiceProvider;
use Modules\Partners\Settings\Schema;

/** @var list<string> $types */
$types = ['local_business', 'chain', 'national_brand', 'online_only', 'regulated', 'group_buy_supplier'];
/** @var list<string> $categories */
$categories = [
    'pharmacy', 'groceries', 'restaurants', 'transport', 'telecoms', 'health_insurance', 'insurance', 'education',
    'clothing', 'electronics', 'banking', 'lending', 'betting', 'alcohol', 'other',
];

return [
    'name' => 'Partners',
    'label' => 'partners.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity', 'Messaging'],
    // Partners hold offers, checks and agreements that later modules build on.
    'can_disable' => false,
    'providers' => [PartnersServiceProvider::class],
    'routes' => ['web' => 'routes/web.php', 'partner' => 'routes/partner.php'],
    'panels' => [
        'partner' => [Home::class],
    ],
    'settings' => Schema::class,
    // Partner types and categories (PARTNERS §4, ADR-037): added by terms:sync, edited by owners in M10.
    'terms' => [
        'partner_type' => array_map(fn (string $slug): array => ['slug' => $slug, 'name' => "partners.terms.partner_type.{$slug}"], $types),
        'partner_category' => array_map(fn (string $slug): array => ['slug' => $slug, 'name' => "partners.terms.partner_category.{$slug}"], $categories),
    ],
    'permissions' => [
        'partners.partners.view',
        'partners.partners.manage',
        'partners.applications.review',
        'partners.requirements.manage',
        'partners.requirements.waive',
        'partners.checks.view',
        'partners.agreements.manage',
        'partners.settings.manage',
        'partners.portal.access',
        'partners.business.manage',
        'partners.brands.manage',
        'partners.locations.manage',
        'partners.agreements.sign',
        'partners.bank.manage',
        'partners.team.manage',
    ],
    // Permissions a partner role (Partner owner, Business manager, ...) may hold (ADR-038).
    'partner_permissions' => [
        'partners.portal.access',
        'partners.business.manage',
        'partners.brands.manage',
        'partners.locations.manage',
        'partners.agreements.sign',
        'partners.bank.manage',
        'partners.team.manage',
    ],
    'help_keys' => ['partners.portal.home'],
];
