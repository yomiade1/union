<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Exceptions\InvalidOrganisationParent;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\Authorise;

/**
 * Adds an organisation to the tree (ORG-01). The parent must be able to hold the
 * type; path and depth are set from the parent in the same transaction and
 * never change (ADR-027). The slug comes from the short name or name, with -2,
 * -3 on clashes, when none is given.
 */
final readonly class CreateOrganisation
{
    public const int SLUG_MAX = 80;

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException without orgs.organisations.manage (here, for an organisation)
     * @throws InvalidOrganisationParent
     * @throws ValidationException when the name is used under the parent, or a given slug is taken
     */
    public function handle(User|string $actor, OrganisationData $data): Organisation
    {
        Authorise::manage($actor, $data->parent);

        $parent = $data->parent;
        if (! $data->type->canHaveParent($parent?->type)) {
            throw InvalidOrganisationParent::for($data->type, $parent?->type);
        }

        if (Organisation::nameTaken($data->name, $parent?->id)) {
            throw ValidationException::withMessages(['name' => __('orgs.errors.name_taken', ['name' => $data->name])]);
        }

        return $this->db->transaction(function () use ($actor, $data, $parent): Organisation {
            $slug = $this->slug($data);
            $id = (int) $this->db->scalar("select nextval(pg_get_serial_sequence('organisations', 'id'))");

            $organisation = new Organisation;
            $organisation->forceFill([
                'id' => $id,
                'parent_id' => $parent?->id,
                'path' => ($parent->path ?? '/').$id.'/',
                'depth' => $parent === null ? 0 : $parent->depth + 1,
                'type' => $data->type,
                'name' => $data->name,
                'short_name' => $data->shortName,
                'slug' => $slug,
                'state' => $data->state,
                'lga' => $data->lga,
            ])->save();
            $organisation->setRelation('parent', $parent);

            $this->audit->by($actor)->record(OrgsAuditAction::ORGANISATION_CREATED, $organisation, after: [
                'name' => $organisation->name,
                'type' => $organisation->type->value,
                'parent' => $parent?->ulid,
                'slug' => $organisation->slug,
                'state' => $organisation->state,
            ]);

            return $organisation;
        });
    }

    private function slug(OrganisationData $data): string
    {
        if ($data->slug !== null && $data->slug !== '') {
            if (self::taken($data->slug)) {
                throw ValidationException::withMessages(['slug' => __('orgs.errors.slug_taken')]);
            }

            return $data->slug;
        }

        $base = Str::limit(Str::slug($data->shortName ?: $data->name), self::SLUG_MAX - 4, '') ?: 'organisation';
        $slug = $base;
        for ($n = 2; self::taken($slug); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private static function taken(string $slug): bool
    {
        return Organisation::unscoped()->withTrashed()->where('slug', $slug)->exists();
    }
}
