<?php

declare(strict_types=1);

namespace Modules\Members\Audit;

use Modules\Core\Audit\AuditAction;

/**
 * Audit names for member lists, decisions, family members and privacy requests
 * (used from S3.05). Keys in before, after and meta never contain the masked
 * substrings (code, tin, pin, token, secret, staff_no, ippis, setting).
 */
interface MembersAuditAction extends AuditAction
{
    public const string LIST_UPLOADED = 'members.list.uploaded';

    public const string LIST_ACTIVATED = 'members.list.activated';

    public const string LIST_DISCARDED = 'members.list.discarded';

    public const string MEMBER_VERIFIED = 'members.member.verified';

    public const string MEMBER_REJECTED = 'members.member.rejected';

    public const string MEMBER_LAPSED = 'members.member.lapsed';

    public const string DEPENDANT_ADDED = 'members.dependant.added';

    public const string DEPENDANT_REMOVED = 'members.dependant.removed';

    public const string DATA_REQUEST_CREATED = 'members.data_request.created';

    public const string DATA_REQUEST_COMPLETED = 'members.data_request.completed';

    public const string DATA_REQUEST_REFUSED = 'members.data_request.refused';

    public const string DATA_REQUEST_STARTED = 'members.data_request.started';

    public const string DATA_REQUEST_DOWNLOADED = 'members.data_request.downloaded';

    public const string ACCOUNT_DELETION_REQUESTED = 'members.account.deletion_requested';

    public const string ACCOUNT_ANONYMISED = 'members.account.anonymised';
}
