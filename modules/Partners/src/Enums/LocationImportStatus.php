<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where a bulk location import is (S4.21): uploaded, then mapped (columns
 * chosen, preview shown), then saved or discarded. Saved and discarded are
 * final.
 */
enum LocationImportStatus: string
{
    case Uploaded = 'uploaded';
    case Mapped = 'mapped';
    case Saved = 'saved';
    case Discarded = 'discarded';

    public function isOpen(): bool
    {
        return $this === self::Uploaded || $this === self::Mapped;
    }
}
