<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Question tasks (S4.11): answered on the task page; nothing is derived, so
 * refresh() leaves the status alone.
 */
final class QuestionTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return Task::urlFor($partner, $requirement->key);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void {}
}
