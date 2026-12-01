<?php

declare(strict_types=1);

namespace Modules\Core\Media;

/**
 * What a stored file is for. The purpose is the first folder of its path and the
 * key the purge log counts by.
 */
interface MediaPurpose
{
    public const string PAYSLIP = 'payslip';

    public const string MEMBER_LIST = 'member_list';

    public const string DATA_EXPORT = 'data_export';

    public const string PARTNER_DOCUMENT = 'partner_document';
}
