<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Support\Authorise;
use Spatie\Permission\Models\Role;

/**
 * Approves a union application (ORG-02): in one transaction the union is made
 * (top level, onboarding until its agreement is accepted), the contact is invited
 * as its Union admin, and the decision is recorded. Needs orgs.applications.review:
 * the union and the invitation are made as 'system' on the reviewer's decision,
 * which is audited under the reviewer.
 */
final readonly class ApproveUnionApplication
{
    public const string ADMIN_ROLE = 'Union admin';

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private CreateOrganisation $createOrganisation,
        private InviteOrgAdmin $invite,
    ) {}

    /**
     * @throws AuthorizationException without orgs.applications.review
     * @throws LogicException when the application is already decided
     */
    public function handle(User $actor, OrganisationApplication $application): Organisation
    {
        if (! PlatformPermission::check($actor, SubmitUnionApplication::REVIEW)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        return $this->db->transaction(function () use ($actor, $application): Organisation {
            $application = OrganisationApplication::query()->lockForUpdate()->findOrFail($application->id);
            if ($application->status !== ApplicationStatus::Submitted) {
                throw new LogicException("Application [{$application->ulid}] is already {$application->status->value}.");
            }

            $details = $application->details;
            $union = $this->createOrganisation->handle(Authorise::SYSTEM, new OrganisationData(
                type: OrganisationType::Union,
                name: $details['name'],
                shortName: $details['short_name'] ?? null,
                state: $details['state'],
            ));

            $role = Role::query()->where('name', self::ADMIN_ROLE)->where('guard_name', Roles::GUARD)->firstOrFail();
            $this->invite->handle(Authorise::SYSTEM, $union, $application->contact_name, $application->contact_email, $role);

            $application->forceFill([
                'status' => ApplicationStatus::Approved,
                'reviewer_id' => $actor->id,
                'decided_at' => Carbon::now(),
                'organisation_id' => $union->id,
            ])->save();

            $this->audit->by($actor)->record(OrgsAuditAction::APPLICATION_APPROVED, $application,
                ['status' => ApplicationStatus::Submitted->value],
                ['status' => ApplicationStatus::Approved->value],
                ['organisation' => $union->ulid],
            );

            return $union;
        });
    }
}
