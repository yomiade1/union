<?php

declare(strict_types=1);

namespace Modules\Core\Tabular;

use finfo;
use ZipArchive;

/**
 * File formats a table can be in: CSV, and Excel .xlsx (S3.06, ADR-032; Core since S4.20).
 */
enum TableFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    /** Sniffed types (finfo) accepted for each format. */
    public const array CSV_MIMES = ['text/plain', 'text/csv'];

    public const string XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** A zip that finfo does not name as a workbook is one when it holds this part. */
    public const string XLSX_WORKBOOK = 'xl/workbook.xml';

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
        return match (true) {
            in_array($mime, self::CSV_MIMES, true) => self::Csv,
            $mime === self::XLSX_MIME => self::Xlsx,
            default => null,
        };
    }

    /**
     * The format of the file at $path from its contents: the sniffed type, or a zip holding a workbook.
     */
    public static function detect(string $path): ?self
    {
        $mime = self::sniff($path);
        $format = self::fromMime($mime);
        if ($format !== null || $mime !== 'application/zip') {
            return $format;
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        $workbook = $zip->locateName(self::XLSX_WORKBOOK) !== false;
        $zip->close();

        return $workbook ? self::Xlsx : null;
    }

    public function mime(): string
    {
        return match ($this) {
            self::Csv => 'text/csv',
            self::Xlsx => self::XLSX_MIME,
        };
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function reader(): TableReader
    {
        return match ($this) {
            self::Csv => new CsvReader,
            self::Xlsx => new XlsxReader,
        };
    }
}
