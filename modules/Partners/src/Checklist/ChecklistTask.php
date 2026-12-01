<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Carbon\CarbonImmutable;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;

/**
 * One task on a partner's setup checklist (S4.10). `done` = submitted, passed
 * or waived; `url` is null when the type has no task page yet; `byStaff` when a
 * staff user completed it; `expiresAt` is a document's expiry date (S4.13).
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
    ) {}

    /**
     * The expiry date of a document that has expired, else null.
     */
    public function expiredOn(): ?CarbonImmutable
    {
        return $this->status === RequirementStatus::Expired ? $this->expiresAt : null;
    }

    /**
     * Counts towards "Send for review": needed, not done, has a task page and not given extra time.
     */
    public function blocksNow(): bool
    {
        return $this->blocking && ! $this->done && $this->url !== null
            && ($this->dueAt === null || ! $this->dueAt->isFuture());
    }
}
