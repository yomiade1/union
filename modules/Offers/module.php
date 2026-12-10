<?php

declare(strict_types=1);

use Modules\Offers\Jobs\EndDueDeals;
use Modules\Offers\Jobs\GoLiveScheduledDeals;
use Modules\Offers\Listeners\GoLiveWithPartner;
use Modules\Offers\Listeners\SendDraftsWithApplication;
use Modules\Offers\OffersServiceProvider;
use Modules\Offers\Panels\Admin\Resources\OfferResource as AdminOfferResource;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Offers\Settings\Schema;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Events\PartnerWentLive;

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
    'panels' => [
        'admin' => [AdminOfferResource::class],
        'partner' => [OfferResource::class],
    ],
    'notifications' => [
        // Staff decided on a deal (S5.14).
        'offers.offer.decided',
    ],
    // Scheduled deals start and due deals end on time (S5.14).
    'schedule' => [
        ['job' => GoLiveScheduledDeals::class, 'cron' => '*/5 * * * *'],
        ['job' => EndDueDeals::class, 'cron' => '*/5 * * * *'],
    ],
    'settings' => Schema::class,
    // A partner sent itself for review (S5.12): its passing draft deals go with it.
    'events' => [
        PartnerSubmitted::class => [SendDraftsWithApplication::class],
        // A partner was approved: its first deals go live with it (S5.14).
        PartnerWentLive::class => [GoLiveWithPartner::class],
    ],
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
    'help_keys' => ['offers.portal.deals', 'offers.portal.create', 'offers.portal.builder', 'offers.portal.preview', 'offers.admin.offers', 'offers.admin.offer_view'],
];
