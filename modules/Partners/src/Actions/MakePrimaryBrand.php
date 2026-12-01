<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\BrandTask;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Makes one of a partner's brands the primary one (S4.18): the old primary
 * loses it in the same transaction (one primary per partner, partial unique
 * index). Audit partners.brand.made_primary, then the brand task is refreshed
 * (it reads the primary brand).
 */
final readonly class MakePrimaryBrand
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private BrandTask $task,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerBrand $brand): void
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($brand->partner_id);
        SaveBrand::authorise($actor, $partner);
        if ($brand->is_primary) {
            return;
        }

        $this->db->transaction(function () use ($actor, $partner, $brand): void {
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
                ->where('is_primary', true)->update(['is_primary' => false, 'updated_at' => now()]);
            $brand->forceFill(['is_primary' => true])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::BRAND_MADE_PRIMARY, $partner, meta: [
                'partner' => $partner->ulid,
                'brand' => $brand->ulid,
            ]);
        });

        $this->task->refreshPartner($partner);
    }
}
