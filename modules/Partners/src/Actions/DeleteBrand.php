<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Deletes a brand that is not the primary one (S4.18). Its locations stay,
 * with no brand; its logo expires now. Audit partners.brand.deleted.
 */
final readonly class DeleteBrand
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException for the primary brand
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerBrand $brand): void
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($brand->partner_id);
        SaveBrand::authorise($actor, $partner);
        if ($brand->is_primary) {
            throw new LogicException('The primary brand cannot be deleted.');
        }

        $this->db->transaction(function () use ($actor, $partner, $brand): void {
            PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('brand_id', $brand->id)
                ->update(['brand_id' => null, 'updated_at' => now()]);
            $logo = $brand->logo_media_id === null ? null : Media::query()->find($brand->logo_media_id);
            $logo?->expireAt(CarbonImmutable::now());
            $ulid = $brand->ulid;
            $brand->delete();

            $this->audit->by($actor)->record(PartnersAuditAction::BRAND_DELETED, $partner, meta: [
                'partner' => $partner->ulid,
                'brand' => $ulid,
            ]);
        });
    }
}
