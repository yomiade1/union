<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Events\PartnerWentLive;
use Modules\Partners\Jobs\RemindDueReviews;
use Modules\Partners\Jobs\RemindExpiringDocuments;
use Modules\Partners\Jobs\ResyncAgreementTasks;
use Modules\Partners\Listeners\MarkPartnerHandedOver;
use Modules\Partners\Listeners\OpenReviewOnSubmit;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;
use Modules\Partners\Panels\Admin\Resources\ReviewResource;
use Modules\Partners\Panels\Partner\Pages\AgreementPage;
use Modules\Partners\Panels\Partner\Pages\BankAccountPage;
use Modules\Partners\Panels\Partner\Pages\Documents;
use Modules\Partners\Panels\Partner\Pages\Home;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Panels\Partner\Pages\Team;
use Modules\Partners\Panels\Partner\Pages\TeamRequests;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\PartnersServiceProvider;
use Modules\Partners\Settings\Schema;
use Modules\Partners\Support\PartnerTerms;

return [
    'name' => 'Partners',
    'label' => 'partners.module.label',
    'version' => '0.1.0',
    'requires' => ['Core', 'Identity', 'Messaging'],
    // Partners hold offers, checks and agreements that later modules build on.
    'can_disable' => false,
    'providers' => [PartnersServiceProvider::class],
    'routes' => ['web' => 'routes/web.php', 'partner' => 'routes/partner.php', 'admin' => 'routes/admin.php'],
    'panels' => [
        // PartnerResource last: its /partners/{record} route must not catch /partners/requirements and /partners/agreements.
        'admin' => [ReviewResource::class, ChangeRequestResource::class, RequirementSetResource::class, AgreementResource::class, PartnerResource::class],
        'partner' => [Home::class, Task::class, Team::class, TeamRequests::class, Documents::class, BankAccountPage::class, BrandResource::class,
            LocationResource::class, AgreementPage::class],
    ],
    'settings' => Schema::class,
    // Partner types and categories (PARTNERS §4, ADR-037): added by terms:sync, edited by owners in M10.
    'terms' => [
        'partner_type' => array_map(fn (string $slug): array => ['slug' => $slug, 'name' => "partners.terms.partner_type.{$slug}"], PartnerTerms::TYPES),
        'partner_category' => array_map(fn (string $slug): array => ['slug' => $slug, 'name' => "partners.terms.partner_category.{$slug}"], PartnerTerms::CATEGORIES),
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
        'partners.reviews.assign',
        'partners.reviews.decide',
        'partners.changes.review',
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
    'notifications' => ['partners.application.received',
        // The apply form answers a taken email like a new one and emails the address instead (M4 close review).
        'partners.apply.email_in_use',
        'partners.access.requested', 'partners.access.declined', 'partners.user.invited',
        'partners.requirement.added', 'partners.application.submitted', 'partners.document.expiring', 'partners.document.expired',
        // Category security (ADR-043, THREAT-MODEL T12): every change of a partner's bank account.
        'partners.bank_account.changed',
        // A new partner agreement version is coming (S4.22).
        'partners.agreement.updated',
        // The PDF copy of a signed partner agreement (S4.23).
        'partners.agreement.signed',
        // Staff set up a partner and ask its owner to finish (S4.24).
        'partners.invited_to_finish',
        // The review queue (S5.03): a round given to a reviewer, due soon, overdue.
        'partners.review.assigned', 'partners.review.due_soon', 'partners.review.overdue',
        // Decisions (S5.05): live, not accepted, a second approval needed.
        'partners.live', 'partners.review.rejected', 'partners.review.second_needed',
        // Changes asked for on exact tasks and fields (S5.06).
        'partners.review.changes_requested',
        // A change asked for after going live was approved or declined (S5.07).
        'partners.change_request.decided',
        // Someone became a Partner owner: a security email to the other owners (S5.08).
        'partners.team.owner_added'],
    // Document expiry reminders and expiry (S4.13), before the working day starts in Lagos; agreement tasks (S4.23) just after midnight.
    'schedule' => [
        ['job' => RemindExpiringDocuments::class, 'cron' => '20 7 * * *', 'timezone' => 'Africa/Lagos'],
        // Agreement tasks on the day a new version comes into force (S4.23).
        ['job' => ResyncAgreementTasks::class, 'cron' => '20 0 * * *', 'timezone' => 'Africa/Lagos'],
        // Review reminders before the due time and overdue notices (S5.03).
        ['job' => RemindDueReviews::class, 'cron' => '*/15 * * * *'],
    ],
    // A partner sent itself for review (S4.10) opens a review round (S5.01).
    'events' => [
        PartnerSubmitted::class => [OpenReviewOnSubmit::class],
        // A partner was approved and went live (S5.05); Offers listens in S5.14.
        PartnerWentLive::class => [],
        // The first sign-in of the owner of a partner our team set up hands it over (S4.24).
        Login::class => [MarkPartnerHandedOver::class],
    ],
    'help_keys' => ['partners.portal.home', 'partners.apply.form', 'partners.apply.not_eligible', 'partners.apply.confirm', 'partners.apply.duplicates', 'partners.portal.team_requests',
        'partners.admin.requirements', 'partners.admin.requirements.edit', 'partners.admin.requirements.history',
        'partners.portal.checklist', 'partners.portal.task', 'partners.portal.documents', 'partners.portal.bank_account',
        'partners.portal.brands', 'partners.portal.brand_edit', 'partners.portal.locations', 'partners.portal.location_edit',
        'partners.portal.locations.import', 'partners.portal.locations.map', 'partners.portal.locations.preview',
        'partners.admin.agreements', 'partners.admin.agreement_edit', 'partners.portal.agreement',
        'partners.admin.partners', 'partners.admin.partner_view', 'partners.admin.partner_create', 'partners.admin.reviews', 'partners.admin.review_workspace',
        'partners.portal.review_status', 'partners.portal.live', 'partners.admin.changes', 'partners.admin.change_view',
        'partners.portal.team', 'partners.staff_sign_in'],
];
