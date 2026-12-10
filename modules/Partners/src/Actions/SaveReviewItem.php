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
use Modules\Partners\Data\ReviewItemData;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\ReviewItem;

/**
 * Adds or changes a review checklist item of a set (S5.02, ADR-046): staff with
 * partners.requirements.manage. The key is fixed once saved and unique among
 * the set's unretired items; English label 3–150, help up to 300. Bumps the
 * set's version and records a revision in one transaction. The audit entry
 * names the changed columns, never their values.
 */
final readonly class SaveReviewItem
{
    public const int LABEL_MIN = 3;

    public const int LABEL_MAX = 150;

    public const int HELP_MAX = 300;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RecordSetRevision $revision,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $staff, RequirementSet $set, ReviewItemData $data, ?ReviewItem $item = null): ReviewItem
    {
        if (! PlatformPermission::check($staff, SaveRequirementSet::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($item !== null && ($item->requirement_set_id !== $set->id || $item->retired_at !== null)) {
            throw new InvalidArgumentException('Only an unretired review item of this set can be changed.');
        }
        if ($item !== null && $data->key !== $item->key) {
            throw ValidationException::withMessages(['key' => __('partners.admin.review_items.errors.key_fixed')]);
        }

        $label = self::texts($data->label);
        $help = self::texts($data->help);
        $validator = Validator::make([
            'key' => $data->key,
            'label' => $label,
            'help' => $help,
            'sort' => $data->sort,
        ], [
            'key' => ['required', 'string', 'max:'.Requirement::KEY_MAX, 'regex:'.Requirement::KEY_PATTERN,
                Rule::unique('review_items', 'key')->where('requirement_set_id', $set->id)->whereNull('retired_at')->ignore($item?->id)],
            'label' => ['array'],
            'label.en' => ['required', 'string', 'min:'.self::LABEL_MIN, 'max:'.self::LABEL_MAX],
            'label.*' => ['string', 'max:'.self::LABEL_MAX],
            'help' => ['array'],
            'help.*' => ['string', 'max:'.self::HELP_MAX],
            'sort' => ['integer', 'min:0', 'max:10000'],
        ], [
            'key.unique' => __('partners.admin.review_items.errors.key_taken'),
            'key.*' => __('partners.requirements.errors.key'),
            'label.en.*' => __('partners.admin.review_items.errors.label', ['min' => self::LABEL_MIN, 'max' => self::LABEL_MAX]),
            'label.*' => __('partners.admin.review_items.errors.label', ['min' => self::LABEL_MIN, 'max' => self::LABEL_MAX]),
            'help.*' => __('partners.admin.review_items.errors.help', ['max' => self::HELP_MAX]),
            'sort.*' => __('partners.requirements.errors.sort'),
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $this->db->transaction(function () use ($staff, $set, $data, $item, $label, $help): ReviewItem {
            $locked = RequirementSet::query()->whereKey($set->id)->lockForUpdate()->firstOrFail();

            $item ??= (new ReviewItem)->forceFill(['requirement_set_id' => $locked->id, 'key' => $data->key]);
            $item->forceFill(['label' => $label, 'help' => $help, 'sort' => $data->sort]);
            $fields = array_values(array_diff(array_keys($item->getDirty()), ['requirement_set_id']));
            $item->save();

            $locked->forceFill(['version' => $locked->version + 1])->save();
            $set->setRawAttributes($locked->getAttributes(), true);
            $this->revision->handle($locked, $staff);

            $this->audit->by($staff)->record(PartnersAuditAction::REVIEW_ITEM_SAVED, $locked, after: [
                'fields' => $fields,
            ], meta: [
                'set' => $locked->ulid,
                'version' => $locked->version,
                'key' => $item->key,
            ]);

            return $item;
        });
    }

    /**
     * Locale => trimmed text, without empty texts.
     *
     * @param  array<string, string>  $texts
     * @return array<string, string>
     */
    private static function texts(array $texts): array
    {
        return array_filter(array_map(fn (string $text): string => trim($text), $texts), fn (string $text): bool => $text !== '');
    }
}
