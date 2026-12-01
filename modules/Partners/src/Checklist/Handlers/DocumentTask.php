<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Document tasks (S4.12): a plain multipart upload on the task page
 * (UploadPartnerDocument). The status is set by the upload, so refresh()
 * leaves it alone (expiry is S4.13).
 */
final class DocumentTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return Task::urlFor($partner, $requirement->key);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void {}
}
