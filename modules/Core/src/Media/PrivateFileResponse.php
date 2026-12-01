<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Transliterator;

/**
 * Streams a stored file with headers that keep it out of caches and stop the
 * browser running it (ADR-033): the stored type, no-store, nosniff and a sandbox
 * CSP, so an HTML or SVG file could not run even if one slipped through.
 * The caller has already checked the owner's policy.
 */
final class PrivateFileResponse
{
    public const string CSP = "default-src 'none'; img-src 'self'; sandbox";

    public static function make(Media $media, string $downloadName, bool $inline): StreamedResponse
    {
        $response = new StreamedResponse(function () use ($media): void {
            $stream = Storage::disk($media->disk)->readStream($media->path);
            if (! is_resource($stream)) {
                return;
            }
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $media->mime,
            'Content-Length' => (string) $media->size,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                self::asciiName($downloadName),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => self::CSP,
        ]);

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * A plain ASCII file name: letters, digits, dot, dash and underscore only.
     */
    public static function asciiName(string $name): string
    {
        $ascii = Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($name);
        $ascii = is_string($ascii) ? $ascii : $name;
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $ascii);
        $ascii = (string) preg_replace('/\.{2,}/', '.', $ascii);
        $ascii = (string) preg_replace('/[-.]*-[-.]*/', '-', $ascii);
        $ascii = trim($ascii, '-.');

        return $ascii === '' ? 'file' : substr($ascii, 0, 100);
    }
}
