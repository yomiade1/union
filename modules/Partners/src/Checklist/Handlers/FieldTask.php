<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Actions\RefreshFieldRequirements;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Field tasks (S4.11): the task page edits partner columns; the status follows
 * whether every required field is filled (RefreshFieldRequirements).
 */
final class FieldTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return Task::urlFor($partner, $requirement->key);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        app(RefreshFieldRequirements::class)->handle($partner);
    }
}
