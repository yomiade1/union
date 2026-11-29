<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\Authorise;

/**
 * Changes an organisation's name, short name, slug, state and LGA. Type and
 * parent never change (ADR-027): the data's type and parent are ignored.
 */
final readonly class UpdateOrganisation
{
    private const array FIELDS = ['name', 'short_name', 'slug', 'state', 'lga'];

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException without orgs.organisations.manage (here, for an organisation)
     * @throws ValidationException when the name is used under the parent, or the slug is taken
     */
    public function handle(User|string $actor, Organisation $organisation, OrganisationData $data): Organisation
    {
        Authorise::manage($actor, $organisation);

        if ($data->name !== $organisation->name && Organisation::nameTaken($data->name, $organisation->parent_id, $organisation->id)) {
            throw ValidationException::withMessages(['name' => __('orgs.errors.name_taken', ['name' => $data->name])]);
        }

        $slug = $data->slug === null || $data->slug === '' ? $organisation->slug : $data->slug;
        if ($slug !== $organisation->slug && Organisation::unscoped()->withTrashed()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => __('orgs.errors.slug_taken')]);
        }

        return $this->db->transaction(function () use ($actor, $organisation, $data, $slug): Organisation {
            $before = $organisation->only(self::FIELDS);
            $organisation->forceFill([
                'name' => $data->name,
                'short_name' => $data->shortName,
                'slug' => $slug,
                'state' => $data->state,
                'lga' => $data->lga,
            ])->save();

            $this->audit->by($actor)->record(OrgsAuditAction::ORGANISATION_UPDATED, $organisation, $before, $organisation->only(self::FIELDS));

            return $organisation;
        });
    }
}
