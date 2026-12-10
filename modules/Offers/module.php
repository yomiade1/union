<?php

declare(strict_types=1);

use Modules\Offers\OffersServiceProvider;
use Modules\Offers\Settings\Schema;

return [
    'name' => 'Offers',
    'label' => 'offers.module.label',
    'version' => '0.1.0',
    // Offers fills contracts in Members (DealsSurface) and Partners (PartnerDeals); they use nothing from it (ADR-044).
    'requires' => ['Core', 'Identity', 'Messaging', 'Orgs', 'Members', 'Partners'],
    // Deals are what members come for: the module cannot be turned off.
    'can_disable' => false,
    'providers' => [OffersServiceProvider::class],
    'routes' => ['web' => 'routes/web.php', 'partner' => 'routes/partner.php', 'admin' => 'routes/admin.php'],
    'settings' => Schema::class,
    // Deal categories (S5.10): added by terms:sync, edited by owners in M10.
    'terms' => [
        'offer_category' => array_map(fn (string $slug): array => ['slug' => $slug, 'name' => "offers.terms.offer_category.{$slug}"], [
            'medicine', 'food', 'transport', 'school', 'health', 'phone_data', 'household', 'clothing', 'services', 'union_services', 'other',
        ]),
    ],
    'permissions' => [
        'offers.offers.view',
        'offers.offers.review',
        'offers.offers.manage',
        'offers.reviews.moderate',
        'offers.reports.manage',
        'offers.featured.manage',
        'offers.settings.manage',
        'offers.deals.manage',
        'offers.codes.check',
        'offers.redemptions.view',
        'offers.redemptions.reverse',
        'offers.reviews.reply',
        'offers.enquiries.answer',
        'offers.union_rules.manage',
        'offers.services.view',
        'offers.services.enquire',
    ],
    // Permissions a partner role may hold (ADR-038).
    'partner_permissions' => [
        'offers.deals.manage',
        'offers.codes.check',
        'offers.redemptions.view',
        'offers.redemptions.reverse',
        'offers.reviews.reply',
        'offers.enquiries.answer',
    ],
    // Permissions an organisation role may hold (ADR-028).
    'org_permissions' => [
        'offers.union_rules.manage',
        'offers.services.view',
        'offers.services.enquire',
    ],
    'help_keys' => [],
];
