<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\Authorise;

/**
 * Suspends, reactivates or activates an organisation, with a reason. A
 * suspended organisation makes everything under it not usable (isUsable()).
 */
final readonly class SetOrganisationStatus
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException without orgs.organisations.manage (here, for an organisation)
     * @throws InvalidArgumentException without a reason
     */
    public function handle(User $actor, Organisation $organisation, OrganisationStatus $status, string $reason): void
    {
        Authorise::manage($actor, $organisation);

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A status change needs a reason.');
        }

        $this->db->transaction(function () use ($actor, $organisation, $status, $reason): void {
            $before = $organisation->status;
            $organisation->status = $status;
            $organisation->save();

            $this->audit->by($actor)->record(
                OrgsAuditAction::ORGANISATION_STATUS_CHANGED,
                $organisation,
                ['status' => $before->value],
                ['status' => $status->value],
                ['reason' => trim($reason)],
            );
        });
    }
}
