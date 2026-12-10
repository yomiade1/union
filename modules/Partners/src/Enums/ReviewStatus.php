<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where a review round is (S5.01): open until decided; withdrawn if the partner
 * leaves review another way.
 */
enum ReviewStatus: string
{
    case Open = 'open';
    case Decided = 'decided';
    case Withdrawn = 'withdrawn';
}
