<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\ReviewItem;

/**
 * Retires a review checklist item (S5.02): rounds opened from now on do not ask
 * for it; the row stays for history. Bumps the set's version and records a
 * revision. Retiring twice changes nothing.
 */
final readonly class RetireReviewItem
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RecordSetRevision $revision,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $staff, ReviewItem $item): void
    {
        if (! PlatformPermission::check($staff, SaveRequirementSet::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($staff, $item): void {
            $set = RequirementSet::query()->whereKey($item->requirement_set_id)->lockForUpdate()->firstOrFail();
            $locked = ReviewItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->retired_at !== null) {
                return;
            }

            $locked->forceFill(['retired_at' => Carbon::now()])->save();
            $item->setRawAttributes($locked->getAttributes(), true);
            $set->forceFill(['version' => $set->version + 1])->save();
            $this->revision->handle($set, $staff);

            $this->audit->by($staff)->record(PartnersAuditAction::REVIEW_ITEM_RETIRED, $set, meta: [
                'set' => $set->ulid,
                'version' => $set->version,
                'key' => $locked->key,
            ]);
        });
    }
}
