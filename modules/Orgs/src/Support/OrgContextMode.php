<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

enum OrgContextMode: string
{
    /** No filter: console, queue, public and member pages, staff with orgs.scope.all. */
    case None = 'none';

    /** The current organisation and everything under it (union portal). */
    case Tree = 'tree';

    /** Nothing (admin staff without orgs.scope.all). */
    case Denied = 'denied';
}
