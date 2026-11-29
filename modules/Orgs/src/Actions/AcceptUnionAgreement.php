<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * A union admin signs the union agreement (ORG-02, placeholder text until M4):
 * the version, time, person and typed name are kept on the union, and an
 * onboarding union becomes active. Needs orgs.agreement.accept at the union.
 * Already accepted: nothing changes. M4's agreement tables copy these values.
 */
final readonly class AcceptUnionAgreement
{
    public const string PERMISSION = 'orgs.agreement.accept';

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Organisation $union, string $signedName): void
    {
        if ($union->type !== OrganisationType::Union) {
            throw new InvalidArgumentException('Only a union accepts the union agreement.');
        }
        if (! OrgAccess::allows($actor, self::PERMISSION, $union)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($actor, $union, $signedName): void {
            $locked = Organisation::unscoped()->lockForUpdate()->findOrFail($union->id);
            if ($locked->agreement_accepted_at !== null) {
                return;
            }

            $version = self::version();
            $before = ['status' => $locked->status->value];
            $locked->forceFill([
                'agreement_version' => $version,
                'agreement_accepted_at' => Carbon::now(),
                'agreement_accepted_by' => $actor->id,
                'agreement_signed_name' => trim($signedName),
                'status' => $locked->status === OrganisationStatus::Onboarding ? OrganisationStatus::Active : $locked->status,
            ])->save();

            $this->audit->by($actor)->record(OrgsAuditAction::AGREEMENT_ACCEPTED, $locked, $before, [
                'status' => $locked->status->value,
                'signed_name' => $locked->agreement_signed_name,
            ], ['version' => $version]);

            $union->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public static function version(): string
    {
        $version = setting('orgs.union_agreement.version');

        return is_string($version) && $version !== '' ? $version : 'draft-1';
    }
}
