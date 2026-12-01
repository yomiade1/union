<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Modules\Members\Enums\RejectReason;

/**
 * The reason a person reads on "Your union could not confirm you" (S3.11). An
 * automatic reject (NoMatch) never says whether the staff number is on the list.
 */
final class RejectionText
{
    public static function for(RejectReason $reason): string
    {
        return (string) __('members.rejected.reasons.'.$reason->value);
    }
}
