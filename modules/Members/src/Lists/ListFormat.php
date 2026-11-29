<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use finfo;

/**
 * File formats a member list can be in. XLSX arrives in S3.06 (ADR-032).
 */
enum ListFormat: string
{
    case Csv = 'csv';

    /** Sniffed types (finfo) accepted for each format. */
    public const array CSV_MIMES = ['text/plain', 'text/csv'];

    /**
     * The type of a file from its contents (finfo), never from its name or the browser's claim.
     */
    public static function sniff(string $path): string
    {
        $mime = is_file($path) ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : false;

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    public static function fromMime(string $mime): ?self
    {
        return in_array($mime, self::CSV_MIMES, true) ? self::Csv : null;
    }

    public function mime(): string
    {
        return 'text/csv';
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function reader(): ListReader
    {
        return new CsvReader;
    }
}
