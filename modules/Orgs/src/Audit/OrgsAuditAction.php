<?php

declare(strict_types=1);

namespace Modules\Orgs\Audit;

use Modules\Core\Audit\AuditAction;

interface OrgsAuditAction extends AuditAction
{
    public const string ORGANISATION_CREATED = 'orgs.organisation.created';

    public const string ORGANISATION_UPDATED = 'orgs.organisation.updated';

    public const string ORGANISATION_STATUS_CHANGED = 'orgs.organisation.status_changed';

    public const string ORG_USER_ADDED = 'orgs.org_user.added';

    public const string ORG_USER_REMOVED = 'orgs.org_user.removed';
}
