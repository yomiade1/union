<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

enum PartnerContextMode: string
{
    /** No filter: console, queue, public pages and the admin panel (which checks platform permissions). */
    case None = 'none';

    /** One partner's rows only (the partner portal's tenant). */
    case Partner = 'partner';

    /** Nothing. */
    case Denied = 'denied';
}
