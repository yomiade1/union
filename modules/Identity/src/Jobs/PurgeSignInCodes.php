<?php

declare(strict_types=1);

namespace Modules\Identity\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Models\SignInCode;

/**
 * Deletes sign-in codes older than 24 hours (docs/SECURITY.md §6). Runs hourly.
 */
final class PurgeSignInCodes implements ShouldQueue
{
    use Queueable;

    public const int KEEP_HOURS = 24;

    public function handle(): void
    {
        $count = SignInCode::query()->where('created_at', '<', Carbon::now()->subHours(self::KEEP_HOURS))->delete();

        Log::info('identity.codes.purged', ['count' => $count]);
    }
}
