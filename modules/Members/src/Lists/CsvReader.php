<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use Generator;
use RuntimeException;
use SplFileObject;

/**
 * Reads CSV member lists (UNI-03) as hostile input: streams with SplFileObject,
 * strips a UTF-8 BOM, picks the delimiter from the first line (comma, semicolon
 * or tab), converts rows that are not valid UTF-8 from Windows-1252, removes
 * control characters, keeps at most MAX_COLUMNS cells of MAX_CELL characters and
 * reads physical lines of at most MAX_LINE_BYTES (a longer line is split, so one
 * huge line cannot exhaust memory). A NUL byte means the file is not text.
 */
final class CsvReader implements ListReader
{
    public const int MAX_COLUMNS = 50;

    public const int MAX_CELL = 200;

    public const int MAX_LINE_BYTES = 65536;

    private const string BOM = "\xEF\xBB\xBF";

    private const array DELIMITERS = [',', ';', "\t"];

    public function preview(string $path, int $rows = 5): array
    {
        $headers = null;
        $preview = [];

        foreach ($this->rows($path) as $row) {
            if ($headers === null) {
                $headers = $row;

                continue;
            }
            $preview[] = $row;
            if (count($preview) >= $rows) {
                break;
            }
        }

        return ['headers' => $headers ?? [], 'rows' => $preview];
    }

    public function rows(string $path): Generator
    {
        $file = $this->open($path);
        $file->setMaxLineLen(self::MAX_LINE_BYTES);
        $delimiter = $this->delimiter($file);
        $file->rewind();

        $number = 0;
        while (! $file->eof()) {
            $cells = $file->fgetcsv($delimiter, '"', '');
            $number++;
            if (! is_array($cells)) {
                continue;
            }

            $row = $this->clean($cells, $number === 1);
            if ($row !== null) {
                yield $number => $row;
            }
        }
    }

    private function open(string $path): SplFileObject
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new UnreadableList('The list file is missing.');
        }

        try {
            return new SplFileObject($path, 'r');
        } catch (RuntimeException) {
            throw new UnreadableList('The list file cannot be opened.');
        }
    }

    /**
     * The most frequent of comma, semicolon and tab in the first line (comma on a tie or none).
     */
    private function delimiter(SplFileObject $file): string
    {
        $file->rewind();
        $line = $file->fgets();

        $best = ',';
        $bestCount = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $count = substr_count($line, $delimiter);
            if ($count > $bestCount) {
                $best = $delimiter;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, string|null>  $cells
     * @return list<string>|null null for a blank row
     */
    private function clean(array $cells, bool $first): ?array
    {
        $cells = array_slice(array_map(fn (?string $cell): string => (string) $cell, array_values($cells)), 0, self::MAX_COLUMNS);

        if ($first && $cells !== [] && str_starts_with($cells[0], self::BOM)) {
            $cells[0] = substr($cells[0], strlen(self::BOM));
        }

        $joined = implode('', $cells);
        if (str_contains($joined, "\0")) {
            throw new UnreadableList('The list file is not text.');
        }
        $convert = ! mb_check_encoding($joined, 'UTF-8');

        $clean = [];
        $blank = true;
        foreach ($cells as $cell) {
            if ($convert) {
                $cell = (string) mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
            }
            $cell = str_replace("\r\n", "\n", $cell);
            // Control, format and private-use characters (zero-width, bidi overrides) go; line breaks inside a cell stay.
            $cell = (string) preg_replace('/[^\P{C}\n]/u', '', $cell);
            $cell = trim($cell);
            $cell = mb_substr($cell, 0, self::MAX_CELL);
            $blank = $blank && $cell === '';
            $clean[] = $cell;
        }

        return $blank ? null : $clean;
    }
}
