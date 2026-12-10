<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\PartnerOwnerAdded;

/**
 * Tells a partner's other owners and its contact email that someone became an
 * owner (S5.08, PARTNERS §11).
 */
final class OwnerNotice
{
    public static function send(Partner $partner, User $owner, User $by): void
    {
        $notice = new PartnerOwnerAdded($partner->ulid, $partner->trading_name, (string) $owner->name, (string) $by->name);
        $others = array_values(array_filter(PartnerOwners::of($partner), fn (User $user): bool => $user->id !== $owner->id));
        if ($others !== []) {
            Notification::send($others, $notice);
        }
        $emails = array_map(fn (User $user): string => mb_strtolower((string) $user->email), [...$others, $owner]);
        if (! in_array(mb_strtolower($partner->contact_email), $emails, true)) {
            Notification::route('mail', $partner->contact_email)->notify($notice);
        }
    }
}
