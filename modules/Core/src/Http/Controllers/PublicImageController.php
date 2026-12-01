<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public images (S4.18, ADR-041) at /m/{media}/{variant}: a public media row and
 * one of its variants, else 404. WebP only, cached for a year as immutable (a new
 * upload is a new ulid), nosniff. Never serves private media.
 */
final class PublicImageController
{
    public const string CACHE = 'public, max-age=31536000, immutable';

    public function show(string $media, string $variant): StreamedResponse
    {
        $row = preg_match('/^[0-9a-z]{26}$/', $media) === 1
            ? Media::query()->where('ulid', $media)->where('visibility', 'public')->first()
            : null;
        $path = $row?->variants[$variant] ?? null;
        abort_unless($row instanceof Media && is_string($path) && Storage::disk($row->disk)->exists($path), 404);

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
        $response->headers->set('Cache-Control', self::CACHE);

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
