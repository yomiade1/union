<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Modules\Partners\Enums\RequirementGroup;

/**
 * One section of the setup checklist with its tasks in order (S4.10).
 */
final readonly class ChecklistGroup
{
    /**
     * @param  list<ChecklistTask>  $tasks
     */
    public function __construct(
        public RequirementGroup $group,
        public string $label,
        public array $tasks,
    ) {}
}
