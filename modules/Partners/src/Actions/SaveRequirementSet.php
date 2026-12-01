<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Data\RequirementSetData;
use Modules\Partners\Enums\PartnerTier;
use Modules\Partners\Jobs\ResyncRequirementSet;
use Modules\Partners\Models\RequirementSet;

/**
 * Adds or changes a requirement set (S4.08, ADR-039): staff with
 * partners.requirements.manage. The name is unique; applies_to holds partner
 * type and category slugs, tier values and state codes (each list empty for
 * any). Every save bumps the version (a new set starts at 1) and records a
 * revision, in one transaction; then partners are resynced (ResyncRequirementSet, S4.10).
 */
final readonly class SaveRequirementSet
{
    public const string PERMISSION = 'partners.requirements.manage';

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RecordSetRevision $revision,
        private Terms $terms,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, ?RequirementSet $set, RequirementSetData $data): RequirementSet
    {
        if (! PlatformPermission::check($actor, self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $appliesTo = $this->validate($set, $data);

        $saved = $this->db->transaction(function () use ($actor, $set, $data, $appliesTo): RequirementSet {
            $set ??= new RequirementSet;
            $isNew = ! $set->exists;
            $set->forceFill([
                'name' => trim($data->name),
                'description' => $data->description === null || trim($data->description) === '' ? null : trim($data->description),
                'applies_to' => $appliesTo,
                'priority' => $data->priority,
                'active' => $data->active,
            ]);
            $fields = array_keys($set->getDirty());
            $set->forceFill(['version' => $isNew ? 1 : $set->version + 1])->save();

            $this->revision->handle($set, $actor);
            $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_SET_SAVED, $set, after: [
                'fields' => $fields,
            ], meta: [
                'set' => $set->ulid,
                'version' => $set->version,
            ]);

            return $set;
        });

        ResyncRequirementSet::dispatch($saved->id)->afterCommit();

        return $saved;
    }

    /**
     * @return array{types: list<string>, tiers: list<string>, categories: list<string>, states: list<string>}
     *
     * @throws ValidationException
     */
    private function validate(?RequirementSet $set, RequirementSetData $data): array
    {
        $input = ['name' => trim($data->name), 'description' => $data->description, 'priority' => $data->priority, 'applies_to' => $data->appliesTo];
        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique('requirement_sets', 'name')->ignore($set?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'priority' => ['integer', 'min:0', 'max:10000'],
            'applies_to' => ['array:'.implode(',', RequirementSet::APPLIES_TO)],
            'applies_to.types' => ['array', 'list'],
            'applies_to.types.*' => ['string', 'distinct', Rule::in(array_keys($this->terms->options('partner_type')))],
            'applies_to.tiers' => ['array', 'list'],
            'applies_to.tiers.*' => ['string', 'distinct', Rule::enum(PartnerTier::class)],
            'applies_to.categories' => ['array', 'list'],
            'applies_to.categories.*' => ['string', 'distinct', Rule::in(array_keys($this->terms->options('partner_category')))],
            'applies_to.states' => ['array', 'list'],
            'applies_to.states.*' => ['string', 'distinct', Rule::in(NigerianStates::CODES)],
        ], [
            'name.required' => __('partners.requirements.errors.name'),
            'name.max' => __('partners.requirements.errors.name'),
            'name.unique' => __('partners.requirements.errors.name_taken'),
            'description.max' => __('partners.requirements.errors.description'),
            'priority.*' => __('partners.requirements.errors.priority'),
            'applies_to' => __('partners.requirements.errors.applies_to'),
            'applies_to.*' => __('partners.requirements.errors.applies_to'),
            'applies_to.*.*' => __('partners.requirements.errors.applies_to'),
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $list = function (string $name) use ($data): array {
            $values = $data->appliesTo[$name] ?? [];

            return array_values(array_map('strval', is_array($values) ? $values : []));
        };

        return ['types' => $list('types'), 'tiers' => $list('tiers'), 'categories' => $list('categories'), 'states' => $list('states')];
    }
}
