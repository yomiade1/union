<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Models\MemberListRow;

/**
 * The matcher's decision, the reason for it and the list row it used.
 */
final readonly class MatchResult
{
    public function __construct(
        public MatchOutcome $outcome,
        public MatchReason $reason,
        public ?MemberListRow $row = null,
        public bool $asRetired = false,
    ) {}
}
