<?php

declare(strict_types=1);

namespace Modules\Identity\Audit;

use Modules\Core\Audit\AuditAction;

interface IdentityAuditAction extends AuditAction
{
    public const string SIGNIN_SUCCEEDED = 'identity.signin.succeeded';

    public const string SIGNIN_FAILED = 'identity.signin.failed';

    public const string SIGNIN_LOCKED = 'identity.signin.locked';

    public const string STAFF_INVITED = 'identity.staff.invited';

    public const string INVITATION_ACCEPTED = 'identity.invitation.accepted';

    public const string ROLES_ASSIGNED = 'identity.user_roles.updated';

    public const string USER_SUSPENDED = 'identity.user.suspended';

    public const string ROLE_CREATED = 'identity.role.created';

    public const string ROLE_UPDATED = 'identity.role.updated';

    public const string EMAIL_CONFIRMED = 'identity.email.confirmed';
}
