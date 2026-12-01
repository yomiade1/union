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
use Modules\Partners\Jobs\ResyncRequirementSet;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;

/**
 * Retires a requirement (S4.08, ADR-039): it stops applying, its key can be
 * used again in the set, and the row stays for history. Bumps the set's
 * version and records a revision. Retiring twice changes nothing.
 */
final readonly class RetireRequirement
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RecordSetRevision $revision,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Requirement $requirement): void
    {
        if (! PlatformPermission::check($actor, SaveRequirementSet::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($actor, $requirement): void {
            $set = RequirementSet::query()->whereKey($requirement->requirement_set_id)->lockForUpdate()->firstOrFail();
            $locked = Requirement::query()->whereKey($requirement->id)->lockForUpdate()->firstOrFail();
            if ($locked->retired_at !== null) {
                return;
            }

            $locked->forceFill(['retired_at' => Carbon::now()])->save();
            $requirement->setRawAttributes($locked->getAttributes(), true);
            $set->forceFill(['version' => $set->version + 1])->save();
            $this->revision->handle($set, $actor);

            $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_RETIRED, $set, meta: [
                'set' => $set->ulid,
                'version' => $set->version,
                'requirement' => $locked->key,
            ]);
        });

        ResyncRequirementSet::dispatch($requirement->requirement_set_id)->afterCommit();
    }
}
