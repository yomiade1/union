<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Daily (02:10 Lagos, one server): deletes every file whose expiry has passed,
 * then its row (ADR-033, SECURITY §6). A file that is already gone is fine, so a
 * second run changes nothing. Logs counts per purpose only, never paths or owners.
 * Foreign keys that point at media are null on delete, so owners keep their rows.
 */
final class PurgeExpiredMedia implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 500;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $now = Carbon::now();
        /** @var array<string, int> $purposes */
        $purposes = [];

        Media::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->chunkById(self::CHUNK, function ($chunk) use (&$purposes): void {
                foreach ($chunk as $media) {
                    /** @var Media $media */
                    $media->deleteFile();
                    // Public images keep one file per variant (S4.18); the largest is also the row's path.
                    foreach ($media->variants as $variant) {
                        if (is_string($variant) && $variant !== $media->path) {
                            Storage::disk($media->disk)->delete($variant);
                        }
                    }
                    if ($media->delete() === true) {
                        $purposes[$media->purpose] = ($purposes[$media->purpose] ?? 0) + 1;
                    }
                }
            });

        ksort($purposes);
        Log::info('media.purged', ['count' => array_sum($purposes), 'purposes' => $purposes]);
    }
}
