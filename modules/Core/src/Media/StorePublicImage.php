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
 * Writes the variants of a public image (S4.18, ADR-041: a brand logo's 128 and
 * 256 px WebP) to the public disk at {purpose}/{Y}/{m}/{ulid}-{name}.webp and
 * records one `media` row: visibility public, `path` the largest variant,
 * `variants` name => path. Served only by PublicImageController (never through
 * a /storage link). When the row cannot be saved the files are removed again.
 */
final class StorePublicImage
{
    public const string DISK = 'public';

    /**
     * @param  array<array-key, ProcessedImage>  $variants  name => image
     */
    public function handle(array $variants, string $purpose, ?Model $owner = null): Media
    {
        if ($variants === []) {
            throw new InvalidArgumentException('A public image needs at least one variant.');
        }
        if (preg_match('/^[a-z_]{1,40}$/', $purpose) !== 1) {
            throw new InvalidArgumentException('The purpose must be 1 to 40 lower-case letters or underscores.');
        }

        $ulid = strtolower((string) Str::ulid());
        $folder = sprintf('%s/%s', $purpose, CarbonImmutable::now()->format('Y/m'));
        $disk = Storage::disk(self::DISK);
        $paths = [];
        $largest = null;

        try {
            foreach ($variants as $name => $image) {
                // A numeric name such as "128" is an integer key in PHP.
                $name = (string) $name;
                if (preg_match('/^[a-z0-9]{1,10}$/', $name) !== 1) {
                    throw new InvalidArgumentException('A variant name must be 1 to 10 lower-case letters or digits.');
                }
                $path = "{$folder}/{$ulid}-{$name}.webp";
                if (! $disk->put($path, $image->contents)) {
                    throw new RuntimeException('The image could not be stored.');
                }
                $paths[$name] = $path;
                if ($largest === null || $image->width * $image->height > $largest[1]->width * $largest[1]->height) {
                    $largest = [$path, $image];
                }
            }

            $media = new Media;
            // A savepoint inside a caller's transaction, so a failed insert leaves that transaction usable.
            DB::transaction(fn () => $media->forceFill([
                'ulid' => $ulid,
                'disk' => self::DISK,
                'path' => $largest[0],
                'mime' => 'image/webp',
                'size' => strlen($largest[1]->contents),
                'width' => $largest[1]->width,
                'height' => $largest[1]->height,
                'variants' => $paths,
                'purpose' => $purpose,
                'owner_type' => $owner?->getMorphClass(),
                'owner_id' => $owner?->getKey(),
                'visibility' => 'public',
            ])->save());
        } catch (Throwable $e) {
            $disk->delete(array_values($paths));

            throw $e;
        }

        return $media;
    }
}
