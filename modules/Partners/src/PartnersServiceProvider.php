<?php

declare(strict_types=1);

namespace Modules\Partners;

use ArrayObject;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\PublicImageCache;
use Modules\Identity\Support\PanelTenants;
use Modules\Partners\Checklist\Handlers\AgreementTask;
use Modules\Partners\Checklist\Handlers\BankAccountTask;
use Modules\Partners\Checklist\Handlers\BrandTask;
use Modules\Partners\Checklist\Handlers\CheckTask;
use Modules\Partners\Checklist\Handlers\DocumentTask;
use Modules\Partners\Checklist\Handlers\FieldTask;
use Modules\Partners\Checklist\Handlers\LocationsTask;
use Modules\Partners\Checklist\Handlers\QuestionTask;
use Modules\Partners\Checklist\Handlers\TeamTask;
use Modules\Partners\Checklist\Handlers\TrainingTask;
use Modules\Partners\Checklist\TaskHandlers;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Contracts\PartnerDeals;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Health\IdentityChecksHealth;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerBrandPolicy;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\LocationAccess;
use Modules\Partners\Support\NoDealsYet;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerContext;
use Modules\Partners\Support\PartnerTenantDirectory;

/**
 * Bindings for the Partners module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class PartnersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job: the partner portal sets it, PartnerScope reads it (ADR-037).
        $this->app->scoped(PartnerContext::class);
        // Checklist task handlers per requirement type, registered by the slices that build task pages.
        $this->app->singleton(TaskHandlers::class);
        // The Offers module rebinds this to show a partner's first deals (S5.04, S5.13).
        $this->app->bindIf(PartnerDeals::class, NoDealsYet::class);

        // What PartnerAccess has read in this request or job (ADR-038).
        $this->app->scoped(PartnerAccess::MEMO, fn (): ArrayObject => new ArrayObject);
        $this->app->scoped(LocationAccess::MEMO, fn (): ArrayObject => new ArrayObject);

        // Identity checks (S4.14, ADR-040): one manager, the driver from partners.checks.driver; on System → Health.
        $this->app->singleton(CheckManager::class);
        $this->app->tag([IdentityChecksHealth::class], 'health.checks');
    }

    public function boot(): void
    {
        Gate::policy(Partner::class, PartnerPolicy::class);
        Gate::policy(PartnerBrand::class, PartnerBrandPolicy::class);
        Gate::policy(PartnerLocation::class, PartnerLocationPolicy::class);

        // The partner portal's tenants (ADR-038): Identity asks through PanelTenants.
        PanelTenants::register('partner', new PartnerTenantDirectory);

        // Brand logos stay out of long-lived caches until the partner is live (M4 close review).
        $this->app->make(PublicImageCache::class)->register(MediaPurpose::BRAND_LOGO, function (Media $media): ?string {
            $brand = PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('logo_media_id', $media->id)->first(['partner_id']);
            $partner = $brand === null ? null : PartnerPolicy::owner($brand->partner_id);
            if ($partner !== null && $partner->isLive()) {
                return null;
            }
            $seconds = setting('partners.brands.logo_cache_seconds');

            return 'public, max-age='.(is_int($seconds) && $seconds >= 0 ? $seconds : 3600);
        });

        // Checklist task pages (S4.11 onwards): every requirement type has one since S4.23.
        $handlers = $this->app->make(TaskHandlers::class);
        $handlers->register(RequirementType::Field, new FieldTask);
        $handlers->register(RequirementType::Question, new QuestionTask);
        $handlers->register(RequirementType::Training, new TrainingTask);
        $handlers->register(RequirementType::Document, new DocumentTask);
        $handlers->register(RequirementType::Check, new CheckTask);
        $handlers->register(RequirementType::BankAccount, new BankAccountTask);
        $handlers->register(RequirementType::Brand, new BrandTask);
        $handlers->register(RequirementType::Locations, new LocationsTask);
        $handlers->register(RequirementType::Team, new TeamTask);
        $handlers->register(RequirementType::Agreement, new AgreementTask);
    }
}
