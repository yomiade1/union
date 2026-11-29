<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Writes a file to the private disk at {purpose}/{Y}/{m}/{ulid}.{extension} and
 * records it (ADR-033). The client's file name is never used. When the row cannot
 * be saved the file is removed again.
 */
final class StorePrivateFile
{
    public function handle(
        string $contents,
        string $mime,
        string $extension,
        string $purpose,
        ?Model $owner = null,
        ?CarbonImmutable $expiresAt = null,
        ?int $width = null,
        ?int $height = null,
    ): Media {
        if (preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {
            throw new InvalidArgumentException('The extension must be 1 to 10 lower-case letters or digits.');
        }
        if (preg_match('/^[a-z_]{1,40}$/', $purpose) !== 1) {
            throw new InvalidArgumentException('The purpose must be 1 to 40 lower-case letters or underscores.');
        }

        $ulid = strtolower((string) Str::ulid());
        $now = CarbonImmutable::now();
        $path = sprintf('%s/%s/%s.%s', $purpose, $now->format('Y/m'), $ulid, $extension);
        $disk = Storage::disk(Media::PRIVATE_DISK);

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('The file could not be stored.');
        }

        $media = new Media;

        try {
            // A savepoint inside a caller's transaction, so a failed insert leaves that transaction usable.
            DB::transaction(fn () => $media->forceFill([
                'ulid' => $ulid,
                'disk' => Media::PRIVATE_DISK,
                'path' => $path,
                'mime' => $mime,
                'size' => strlen($contents),
                'width' => $width,
                'height' => $height,
                'purpose' => $purpose,
                'owner_type' => $owner?->getMorphClass(),
                'owner_id' => $owner?->getKey(),
                'visibility' => 'private',
                'expires_at' => $expiresAt,
            ])->save());
        } catch (Throwable $e) {
            $disk->delete($path);

            throw $e;
        }

        return $media;
    }
}
