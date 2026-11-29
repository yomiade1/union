<?php

declare(strict_types=1);

namespace Modules\Core\Errors;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Notifications\ErrorDigest;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Daily: when core.errors.digest_enabled is on and error groups were new or
 * re-opened in the last 24 hours, emails active staff with core.health.view.
 */
final class SendErrorDigest implements ShouldQueue
{
    use Queueable;

    /** Groups listed in one email; the rest are on the System errors page. */
    public const int LIMIT = 50;

    public function handle(): void
    {
        if (setting('core.errors.digest_enabled') !== true) {
            return;
        }

        $since = Carbon::now()->subDay();
        $groups = SystemError::query()
            ->where(fn ($query) => $query->where('first_seen_at', '>=', $since)->orWhere('reopened_at', '>=', $since))
            ->orderByDesc('count')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (SystemError $error): array => [
                'class' => $error->class,
                'message' => $error->message,
                'count' => $error->count,
                'reopened' => $error->reopened_at !== null && $error->reopened_at->greaterThanOrEqualTo($since) && $error->first_seen_at->lessThan($since),
            ])
            ->values()
            ->all();

        if ($groups === []) {
            return;
        }

        try {
            $recipients = User::permission('core.health.view')->where('status', UserStatus::Active)->get();
        } catch (PermissionDoesNotExist) {
            return;
        }

        Notification::send($recipients, new ErrorDigest(array_values($groups)));
    }
}
