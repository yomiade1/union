<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use Closure;

/**
 * The Cache-Control header of a public image (/m/{media}/{variant}). By default a
 * year and immutable (a new upload is a new ulid); a module may register a
 * shorter policy for a purpose, for images that should not live in caches yet
 * (a brand logo of a partner that is not live). A singleton.
 */
final class PublicImageCache
{
    public const string LONG = 'public, max-age=31536000, immutable';

    /** @var array<string, Closure(Media): ?string> */
    private array $policies = [];

    /**
     * @param  Closure(Media): ?string  $policy  the header, or null for the long default
     */
    public function register(string $purpose, Closure $policy): void
    {
        $this->policies[$purpose] = $policy;
    }

    public function header(Media $media): string
    {
        $policy = $this->policies[(string) $media->purpose] ?? null;

        return ($policy === null ? null : $policy($media)) ?? self::LONG;
    }
}
