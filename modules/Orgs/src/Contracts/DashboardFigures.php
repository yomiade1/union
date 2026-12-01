<?php

declare(strict_types=1);

namespace Modules\Orgs\Contracts;

use Modules\Orgs\Models\Organisation;

/**
 * A union portal dashboard widget that can say whether it has real figures for an
 * organisation. The dashboard keeps its empty state until a visible widget has some.
 */
interface DashboardFigures
{
    public static function hasFigures(Organisation $organisation): bool;
}
