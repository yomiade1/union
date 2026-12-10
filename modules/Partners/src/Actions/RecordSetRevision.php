<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Modules\Identity\Models\User;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\RequirementSetRevision;
use Modules\Partners\Models\ReviewItem;

/**
 * Stores the set as it is now, at its current version (S4.08): the set and its
 * unretired requirements and review items (S5.01). Called by the actions that change a set, inside
 * their transaction, after the version went up.
 */
final class RecordSetRevision
{
    public function handle(RequirementSet $set, ?User $by): RequirementSetRevision
    {
        $requirements = Requirement::query()->where('requirement_set_id', $set->id)->whereNull('retired_at')
            ->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Requirement $r): array => [
                'ulid' => $r->ulid,
                'key' => $r->key,
                'group' => $r->group->value,
                'type' => $r->type->value,
                'label' => $r->label,
                'why' => $r->why,
                'minutes' => $r->minutes,
                'blocking' => $r->blocking,
                'waivable' => $r->waivable,
                'auto_pass' => $r->auto_pass,
                'expires' => $r->expires,
                'help_key' => $r->help_key,
                'rules' => $r->rules,
                'sort' => $r->sort,
            ])->values()->all();

        $reviewItems = ReviewItem::query()->where('requirement_set_id', $set->id)->whereNull('retired_at')
            ->orderBy('sort')->orderBy('id')->get()
            ->map(fn (ReviewItem $i): array => [
                'ulid' => $i->ulid,
                'key' => $i->key,
                'label' => $i->label,
                'help' => $i->help,
                'sort' => $i->sort,
            ])->values()->all();

        $revision = new RequirementSetRevision;
        $revision->forceFill([
            'requirement_set_id' => $set->id,
            'version' => $set->version,
            'snapshot' => [
                'set' => [
                    'ulid' => $set->ulid,
                    'name' => $set->name,
                    'description' => $set->description,
                    'applies_to' => $set->applies_to,
                    'priority' => $set->priority,
                    'version' => $set->version,
                    'active' => $set->active,
                ],
                'requirements' => $requirements,
                'review_items' => $reviewItems,
            ],
            'changed_by' => $by?->id,
        ])->save();

        return $revision;
    }
}
