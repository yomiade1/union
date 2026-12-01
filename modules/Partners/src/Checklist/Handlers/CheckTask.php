<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Check tasks (S4.16): CAC, tax number and NIN lookups on the task page, with
 * an upload when the check cannot run (fallback). The status is set by the
 * lookup, the confirmation or the upload, so refresh() leaves it alone.
 */
final class CheckTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return Task::urlFor($partner, $requirement->key);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void {}
}
