<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist;

use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * What a checklist task type knows (S4.10, ADR-039): where the partner does
 * the task, and how to recompute a status derived from other data (brand,
 * locations, agreement). Registered per type in TaskHandlers by the slice that
 * builds the task page. url() is null while the task cannot be done yet (the
 * agreement task with no partner agreement in force, S4.23): such a task shows
 * "Not available yet" and does not block.
 */
interface TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): ?string;

    public function refresh(Partner $partner, PartnerRequirement $row): void;
}
