<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

/**
 * The answer to an identity check (S4.14, ADR-040): the provider found the
 * record, said it does not exist, or could not be asked (an error code says why).
 */
enum CheckStatus: string
{
    case Found = 'found';
    case NotFound = 'not_found';
    case Unavailable = 'unavailable';
}
