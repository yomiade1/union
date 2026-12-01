<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

/**
 * The default partner types and categories (PARTNERS §4) the manifest declares
 * as taxonomy terms, also the options of partners.apply.restricted_categories.
 */
final class PartnerTerms
{
    public const array TYPES = ['local_business', 'chain', 'national_brand', 'online_only', 'regulated', 'group_buy_supplier'];

    public const array CATEGORIES = [
        'pharmacy', 'groceries', 'restaurants', 'transport', 'telecoms', 'health_insurance', 'insurance', 'education',
        'clothing', 'electronics', 'banking', 'lending', 'betting', 'alcohol', 'other',
    ];
}
