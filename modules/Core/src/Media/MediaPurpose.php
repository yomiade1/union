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

    /** Public: a partner brand's logo, 128 and 256 px WebP (S4.18, ADR-041). */
    public const string BRAND_LOGO = 'brand_logo';

    /** Private: a partner's location import file, kept 24 hours (S4.21). */
    public const string LOCATION_IMPORT = 'location_import';
}
