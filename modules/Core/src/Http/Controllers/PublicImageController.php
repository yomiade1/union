<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\Media;
use Modules\Core\Media\PublicImageCache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public images (S4.18, ADR-041) at /m/{media}/{variant}: a public media row and
 * one of its variants, else 404 (also once the row has expired, before the purge
 * removes the files). WebP only, nosniff; Cache-Control from PublicImageCache (a
 * year and immutable unless the purpose's module says otherwise). Never serves
 * private media.
 */
final class PublicImageController
{
    public function show(string $media, string $variant): StreamedResponse
    {
        $row = preg_match('/^[0-9a-z]{26}$/', $media) === 1
            ? Media::query()->where('ulid', $media)->where('visibility', 'public')->first()
            : null;
        $path = $row?->variants[$variant] ?? null;
        abort_unless($row instanceof Media && is_string($path) && ($row->expires_at === null || $row->expires_at->isFuture())
            && Storage::disk($row->disk)->exists($path), 404);

        $response = new StreamedResponse(function () use ($row, $path): void {
            $stream = Storage::disk($row->disk)->readStream($path);
            if (! is_resource($stream)) {
                return;
            }
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', app(PublicImageCache::class)->header($row));

        return $response;
    }

    /**
     * The address of a public image variant.
     */
    public static function url(Media $media, string $variant): string
    {
        return route('core.media.public', ['media' => $media->ulid, 'variant' => $variant]);
    }
}
