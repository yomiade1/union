<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Carbon\CarbonImmutable;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;

/**
 * One task on a partner's setup checklist (S4.10). `done` = submitted, passed
 * or waived; `url` is null when the task has no page right now (an agreement
 * with no version in force) or its type has no handler; `handled` is false for
 * the latter, which fails closed: a needed task with no handler blocks Send for
 * review. `byStaff` when a staff user completed it; `expiresAt` is a document's
 * expiry date (S4.13); `changeNote` the notes of the open change requests on
 * it or its fields (S5.06).
 */
final readonly class ChecklistTask
{
    public function __construct(
        public string $key,
        public RequirementType $type,
        public string $label,
        public string $why,
        public int $minutes,
        public bool $blocking,
        public RequirementStatus $status,
        public bool $done,
        public ?CarbonImmutable $dueAt,
        public ?string $note,
        public bool $fallback,
        public ?string $url,
        public bool $byStaff,
        public ?CarbonImmutable $earlyReviewAt = null,
        public ?CarbonImmutable $expiresAt = null,
        public bool $handled = true,
        public ?string $changeNote = null,
    ) {}

    /**
     * A reviewer asked for a change to this task, or a field it holds, that is still open (S5.06).
     */
    public function needsChange(): bool
    {
        return $this->changeNote !== null;
    }

    /**
     * The expiry date of a document that has expired, else null.
     */
    public function expiredOn(): ?CarbonImmutable
    {
        return $this->status === RequirementStatus::Expired ? $this->expiresAt : null;
    }

    /**
     * Counts towards "Send for review": needed, not done, not given extra time, and either has a task page or has
     * no handler at all (fail closed). A handled task with no page right now (no agreement in force) does not count.
     */
    public function blocksNow(): bool
    {
        return $this->blocking && ! $this->done && ($this->url !== null || ! $this->handled)
            && ($this->dueAt === null || ! $this->dueAt->isFuture());
    }
}
