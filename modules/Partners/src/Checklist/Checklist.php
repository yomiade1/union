<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Modules\Identity\Enums\UserType;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;

/**
 * A partner's setup checklist (S4.10, PARTNERS §5 Stage 2): the partner's
 * applying rows joined to its resolved requirements (one query each), grouped
 * in RequirementGroup order. A row whose key no longer resolves, or a resolved
 * key with no row yet, is left out until SyncPartnerRequirements runs.
 */
final readonly class Checklist
{
    /**
     * @param  list<ChecklistGroup>  $groups
     */
    public function __construct(
        public Partner $partner,
        public array $groups,
    ) {}

    public static function for(Partner $partner): self
    {
        $resolved = app(RequirementResolver::class)->for($partner);
        $handlers = app(TaskHandlers::class);

        $rows = PartnerRequirement::query()
            ->leftJoin('users', 'users.id', '=', 'partner_requirements.completed_by_user_id')
            ->where('partner_requirements.partner_id', $partner->id)
            ->where('partner_requirements.applies', true)
            ->get(['partner_requirements.*', 'users.type as completed_by_type'])
            ->keyBy('requirement_key');

        /** @var array<string, list<ChecklistTask>> $byGroup */
        $byGroup = [];
        foreach ($resolved as $requirement) {
            $row = $rows->get($requirement->key);
            if (! $row instanceof PartnerRequirement) {
                continue;
            }

            $handler = $handlers->for($requirement->type);
            $byGroup[$requirement->group->value][] = new ChecklistTask(
                key: $requirement->key,
                type: $requirement->type,
                label: $requirement->label(),
                why: $requirement->why(),
                minutes: $requirement->minutes,
                blocking: $requirement->blocking,
                status: $row->status,
                done: $row->status->isDone(),
                dueAt: $row->due_at,
                note: $row->note,
                fallback: $row->fallback,
                url: $handler?->url($partner, $requirement),
                byStaff: $row->getAttribute('completed_by_type') === UserType::Staff->value,
                earlyReviewAt: $row->early_review_at,
                expiresAt: $row->expires_at,
                handled: $handler !== null,
            );
        }

        $groups = [];
        foreach (RequirementGroup::cases() as $group) {
            if (isset($byGroup[$group->value])) {
                $groups[] = new ChecklistGroup($group, $group->label(), $byGroup[$group->value]);
            }
        }

        return new self($partner, $groups);
    }

    /**
     * @return list<ChecklistTask>
     */
    public function tasks(): array
    {
        $tasks = [];
        foreach ($this->groups as $group) {
            array_push($tasks, ...$group->tasks);
        }

        return $tasks;
    }

    public function find(string $key): ?ChecklistTask
    {
        foreach ($this->tasks() as $task) {
            if ($task->key === $key) {
                return $task;
            }
        }

        return null;
    }

    public function done(): int
    {
        return count(array_filter($this->tasks(), fn (ChecklistTask $task): bool => $task->done));
    }

    public function total(): int
    {
        return count($this->tasks());
    }

    /**
     * Minutes of the tasks not done yet.
     */
    public function minutesLeft(): int
    {
        return array_sum(array_map(fn (ChecklistTask $task): int => $task->done ? 0 : $task->minutes, $this->tasks()));
    }

    /**
     * Needed tasks still to do: not optional, not given extra time (a future due date), and with a task page or no
     * handler at all (ChecklistTask::blocksNow()).
     *
     * @return list<ChecklistTask>
     */
    public function blockingLeft(): array
    {
        return array_values(array_filter($this->tasks(), fn (ChecklistTask $task): bool => $task->blocksNow()));
    }

    public function canSubmit(): bool
    {
        return $this->partner->isEditable() && $this->blockingLeft() === [];
    }
}
