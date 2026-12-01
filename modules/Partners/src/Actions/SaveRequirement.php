<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Data\RequirementData;
use Modules\Partners\Jobs\ResyncRequirementSet;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Requirements\RequirementRules;

/**
 * Adds or changes a requirement in a set (S4.08, ADR-039): staff with
 * partners.requirements.manage. The rules are checked for the type
 * (RequirementRules); the key is unique among the set's unretired
 * requirements; a saved requirement keeps its key and type (retire it and add
 * a new one). Bumps the set's version and records a revision, in one
 * transaction. The audit entry names the changed columns, never their values.
 */
final readonly class SaveRequirement
{
    public const int MINUTES_MAX = 120;

    public const int LABEL_MAX = 120;

    public const int WHY_MAX = 300;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RecordSetRevision $revision,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, RequirementSet $set, ?Requirement $requirement, RequirementData $data): Requirement
    {
        if (! PlatformPermission::check($actor, SaveRequirementSet::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($requirement !== null && ($requirement->requirement_set_id !== $set->id || $requirement->retired_at !== null)) {
            throw new InvalidArgumentException('Only an unretired requirement of this set can be changed.');
        }

        $this->validate($set, $requirement, $data);
        $rules = RequirementRules::validate($data->type, $data->rules);

        $saved = $this->db->transaction(function () use ($actor, $set, $requirement, $data, $rules): Requirement {
            $locked = RequirementSet::query()->whereKey($set->id)->lockForUpdate()->firstOrFail();

            $requirement ??= (new Requirement)->forceFill([
                'requirement_set_id' => $locked->id,
                'key' => $data->key,
                'type' => $data->type,
            ]);
            $requirement->forceFill([
                'group' => $data->group,
                'label' => self::texts($data->label),
                'why' => self::texts($data->why),
                'minutes' => $data->minutes,
                'blocking' => $data->blocking,
                'waivable' => $data->waivable,
                'auto_pass' => $data->autoPass,
                'expires' => $data->expires,
                'help_key' => $data->helpKey === null || trim($data->helpKey) === '' ? null : trim($data->helpKey),
                'rules' => $rules,
                'sort' => $data->sort,
            ]);
            $fields = array_values(array_diff(array_keys($requirement->getDirty()), ['requirement_set_id']));
            $requirement->save();

            $locked->forceFill(['version' => $locked->version + 1])->save();
            $set->setRawAttributes($locked->getAttributes(), true);
            $this->revision->handle($locked, $actor);

            $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_SAVED, $locked, after: [
                'fields' => $fields,
            ], meta: [
                'set' => $locked->ulid,
                'version' => $locked->version,
                'requirement' => $requirement->key,
            ]);

            return $requirement;
        });

        ResyncRequirementSet::dispatch($set->id)->afterCommit();

        return $saved;
    }

    /**
     * @throws ValidationException
     */
    private function validate(RequirementSet $set, ?Requirement $requirement, RequirementData $data): void
    {
        $errors = [];
        if ($requirement !== null) {
            if ($data->key !== $requirement->key) {
                $errors['key'] = __('partners.requirements.errors.key_fixed');
            }
            if ($data->type !== $requirement->type) {
                $errors['type'] = __('partners.requirements.errors.type_fixed');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $validator = Validator::make([
            'key' => $data->key,
            'minutes' => $data->minutes,
            'label' => $data->label,
            'why' => $data->why,
            'help_key' => $data->helpKey,
            'sort' => $data->sort,
        ], [
            'key' => ['required', 'string', 'max:'.Requirement::KEY_MAX, 'regex:'.Requirement::KEY_PATTERN,
                Rule::unique('requirements', 'key')->where('requirement_set_id', $set->id)->whereNull('retired_at')->ignore($requirement?->id)],
            'minutes' => ['integer', 'min:1', 'max:'.self::MINUTES_MAX],
            'label' => ['array'],
            'label.*' => ['nullable', 'string', 'max:'.self::LABEL_MAX],
            'why' => ['array'],
            'why.*' => ['nullable', 'string', 'max:'.self::WHY_MAX],
            'help_key' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_.]+$/'],
            'sort' => ['integer', 'min:0', 'max:10000'],
        ], [
            'key.unique' => __('partners.requirements.errors.key_taken'),
            'key.*' => __('partners.requirements.errors.key'),
            'minutes.*' => __('partners.requirements.errors.minutes', ['max' => self::MINUTES_MAX]),
            'label' => __('partners.requirements.errors.label', ['max' => self::LABEL_MAX]),
            'label.*' => __('partners.requirements.errors.label', ['max' => self::LABEL_MAX]),
            'why' => __('partners.requirements.errors.why', ['max' => self::WHY_MAX]),
            'why.*' => __('partners.requirements.errors.why', ['max' => self::WHY_MAX]),
            'help_key.*' => __('partners.requirements.errors.help_key'),
            'sort.*' => __('partners.requirements.errors.sort'),
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * Locale => text, without empty texts.
     *
     * @param  array<string, string>  $texts
     * @return array<string, string>
     */
    private static function texts(array $texts): array
    {
        return array_filter(array_map(fn (string $text): string => trim($text), $texts), fn (string $text): bool => $text !== '');
    }
}
