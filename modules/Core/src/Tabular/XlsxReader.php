<?php

declare(strict_types=1);

namespace Modules\Core\Tabular;

use Generator;
use ValueError;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx member list (UNI-03, ADR-032) with PHP's zip
 * and XMLReader, as hostile input:
 * - zip bomb limits from the central directory before anything is read: at most
 *   MAX_ENTRIES entries, MAX_ENTRY_BYTES each and MAX_TOTAL_BYTES together
 *   (uncompressed, as declared), and a part that unpacks to more than it
 *   declared fails while it is read (ZipEntryLimit);
 * - every part is streamed with LIBXML_NONET, no entity substitution and no DTD
 *   loading, and any DOCTYPE makes the file unreadable;
 * - at most MAX_SHARED_STRINGS shared strings are held in memory.
 * Cells: shared strings (rich text runs joined, phonetic hints left out), inline
 * strings, str/b/e/d as written, numbers as written (whole numbers without ".0",
 * scientific notation expanded when whole), cached formula values (formulas are
 * never evaluated), dates left as their serial number. Cell references place
 * values; missing cells are empty. Same column and cell limits as CsvReader.
 */
final class XlsxReader implements TableReader
{
    public const int MAX_ENTRIES = 200;

    public const int MAX_ENTRY_BYTES = 104857600;

    public const int MAX_TOTAL_BYTES = 209715200;

    public const int MAX_SHARED_STRINGS = 1000000;

    private const string MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const int FLAGS = LIBXML_NONET | LIBXML_COMPACT;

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
        $zip = $this->open($path);
        $errors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $sheet = $this->firstSheet($zip);
            $strings = $this->sharedStrings($zip);

            yield from $this->sheetRows($zip, $sheet, $strings);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
            $zip->close();
        }
    }

    private function open(string $path): ZipArchive
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new UnreadableTable('The list file is missing.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnreadableTable('The list file is not a zip.');
        }

        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();

            throw new UnreadableTable('The workbook has too many parts.');
        }

        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $size = is_array($stat) ? $stat['size'] : PHP_INT_MAX;
            $total += $size;
            if ($size > self::MAX_ENTRY_BYTES || $total > self::MAX_TOTAL_BYTES) {
                $zip->close();

                throw new UnreadableTable('The workbook is too large when unpacked.');
            }
        }

        return $zip;
    }

    /**
     * The path of the first sheet: its relationship id in xl/workbook.xml, its target in the workbook's relationships.
     */
    private function firstSheet(ZipArchive $zip): string
    {
        $id = null;
        $xml = $this->part($zip, 'xl/workbook.xml');
        while ($this->read($xml)) {
            if ($this->isElement($xml, 'sheet')) {
                $id = $xml->getAttributeNs('id', self::REL);
                break;
            }
        }
        $xml->close();
        if ($id === null || $id === '') {
            throw new UnreadableTable('The workbook has no sheet.');
        }

        $target = null;
        $xml = $this->part($zip, 'xl/_rels/workbook.xml.rels');
        while ($this->read($xml)) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'Relationship'
                && $xml->namespaceURI === self::PACKAGE_REL && $xml->getAttribute('Id') === $id) {
                $target = $xml->getAttribute('Target');
                break;
            }
        }
        $xml->close();
        if ($target === null || $target === '') {
            throw new UnreadableTable('The first sheet cannot be found.');
        }

        $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        $path = (string) preg_replace('#(^|/)\./#', '$1', $path);
        if (str_contains($path, '..') || $zip->locateName($path) === false) {
            throw new UnreadableTable('The first sheet cannot be found.');
        }

        return $path;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        $xml = $this->part($zip, 'xl/sharedStrings.xml');
        while ($this->read($xml)) {
            if ($this->isElement($xml, 'si')) {
                if (count($strings) >= self::MAX_SHARED_STRINGS) {
                    throw new UnreadableTable('The workbook has too many strings.');
                }
                $strings[] = Cell::clean($this->text($xml, 'si'));
            }
        }
        $xml->close();

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return Generator<int, list<string>>
     */
    private function sheetRows(ZipArchive $zip, string $sheet, array $strings): Generator
    {
        $xml = $this->part($zip, $sheet);
        $last = 0;

        try {
            while ($this->read($xml)) {
                if (! $this->isElement($xml, 'row')) {
                    continue;
                }

                $r = (int) $xml->getAttribute('r');
                $number = $r > $last ? $r : $last + 1;
                $last = $number;

                $row = $xml->isEmptyElement ? null : $this->cells($xml, $strings);
                if ($row !== null) {
                    yield $number => $row;
                }
            }
        } finally {
            $xml->close();
        }
    }

    /**
     * The cells of the current <row>, by column, empty strings in gaps.
     *
     * @param  list<string>  $strings
     * @return list<string>|null null for a blank row
     */
    private function cells(XMLReader $xml, array $strings): ?array
    {
        $cells = [];
        $next = 0;

        while ($this->read($xml)) {
            if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'row') {
                break;
            }
            if (! $this->isElement($xml, 'c')) {
                continue;
            }

            $column = self::column((string) $xml->getAttribute('r')) ?? $next;
            $next = $column + 1;
            $type = (string) $xml->getAttribute('t');
            $value = $xml->isEmptyElement ? '' : $this->cellValue($xml, $type, $strings);

            if ($column < CsvReader::MAX_COLUMNS) {
                $cells[$column] = Cell::clean($value);
            }
        }

        $cells = array_filter($cells, fn (string $cell): bool => $cell !== '');
        if ($cells === []) {
            return null;
        }

        $row = [];
        for ($column = 0, $last = max(array_keys($cells)); $column <= $last; $column++) {
            $row[] = $cells[$column] ?? '';
        }

        return $row;
    }

    /**
     * @param  list<string>  $strings
     */
    private function cellValue(XMLReader $xml, string $type, array $strings): string
    {
        $value = '';
        $inline = '';

        while ($this->read($xml)) {
            if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'c') {
                break;
            }
            if ($this->isElement($xml, 'v')) {
                $value = $xml->isEmptyElement ? '' : $this->text($xml, 'v');
            } elseif ($this->isElement($xml, 'is')) {
                $inline = $xml->isEmptyElement ? '' : $this->text($xml, 'is');
            }
        }

        return match ($type) {
            's' => $strings[(int) $value] ?? '',
            'inlineStr' => $inline,
            'str', 'b', 'e', 'd' => $value,
            default => self::number($value),
        };
    }

    /**
     * The text inside the current element up to its end tag: <t> runs joined, phonetic runs (<rPh>) left out.
     */
    private function text(XMLReader $xml, string $element): string
    {
        $text = '';
        $phonetic = 0;

        while ($this->read($xml)) {
            if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === $element) {
                break;
            }
            if ($this->isElement($xml, 'rPh') && ! $xml->isEmptyElement) {
                $phonetic++;
            } elseif ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'rPh') {
                $phonetic--;
            } elseif ($phonetic === 0 && in_array($xml->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::SIGNIFICANT_WHITESPACE, XMLReader::WHITESPACE], true)) {
                $text .= $xml->value;
            }
            if (strlen($text) > Cell::MAX * 8) {
                // Enough for any cell: the rest is skipped, not held in memory.
                $text = substr($text, 0, Cell::MAX * 8);
            }
        }

        return $text;
    }

    /**
     * A number as written: whole numbers without a decimal part, scientific notation expanded when whole.
     */
    public static function number(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^-?\d+$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^(-?\d+)\.0+$/', $value, $match) === 1) {
            return $match[1];
        }
        if (is_numeric($value) && stripos($value, 'e') !== false) {
            $float = (float) $value;
            if (is_finite($float) && floor($float) === $float && abs($float) < 1e15) {
                return number_format($float, 0, '.', '');
            }
        }

        return $value;
    }

    /**
     * The 0-based column of a reference such as "B7" (null when there is none).
     */
    public static function column(string $reference): ?int
    {
        if (preg_match('/^([A-Z]{1,3})\d*$/', strtoupper($reference), $match) !== 1) {
            return null;
        }

        $column = 0;
        foreach (str_split($match[1]) as $letter) {
            $column = $column * 26 + (ord($letter) - 64);
        }

        return $column - 1;
    }

    private function part(ZipArchive $zip, string $name): XMLReader
    {
        $stat = $zip->statName($name);
        $stream = $zip->getStream($name);
        if ($stream === false || $stat === false) {
            throw new UnreadableTable('A workbook part is missing.');
        }
        // Never more out of the part than it declared (checked against the limits in open()).
        ZipEntryLimit::register();
        if (stream_filter_append($stream, ZipEntryLimit::NAME, STREAM_FILTER_READ, $stat['size']) === false) {
            throw new UnreadableTable('A workbook part cannot be read.');
        }

        try {
            $xml = XMLReader::fromStream($stream, null, self::FLAGS);
        } catch (ValueError) {
            throw new UnreadableTable('A workbook part cannot be read.');
        }
        $xml->setParserProperty(XMLReader::LOADDTD, false);
        $xml->setParserProperty(XMLReader::SUBST_ENTITIES, false);

        return $xml;
    }

    /**
     * The next node; a DOCTYPE or broken XML makes the file unreadable.
     */
    private function read(XMLReader $xml): bool
    {
        $read = @$xml->read();
        if ($read && $xml->nodeType === XMLReader::DOC_TYPE) {
            throw new UnreadableTable('The workbook declares a document type.');
        }
        if (! $read && libxml_get_last_error() !== false) {
            libxml_clear_errors();

            throw new UnreadableTable('The workbook is not well formed.');
        }

        return $read;
    }

    private function isElement(XMLReader $xml, string $name): bool
    {
        return $xml->nodeType === XMLReader::ELEMENT && $xml->localName === $name && $xml->namespaceURI === self::MAIN;
    }
}
