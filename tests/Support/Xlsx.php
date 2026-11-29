<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use ZipArchive;

/**
 * Builds small .xlsx files for tests with ZipArchive (no committed binaries).
 * Cells are written as given: Xlsx::cell('A1', 's', '0') or Xlsx::inline('B1', 'Okafor').
 */
final class Xlsx
{
    private const string MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * A workbook whose sheets are given as <sheetData> inner XML, first sheet first. The first
     * sheet is stored as the LAST worksheet file, so a reader must follow the relationships.
     *
     * @param  list<string>  $sheets  inner XML of each sheet's <sheetData>
     * @param  list<string>|null  $shared  shared strings (plain), or null for no sharedStrings.xml
     * @param  array<string, string>  $extra  more entries (name => contents)
     */
    public static function workbook(string $path, array $sheets, ?array $shared = null, array $extra = [], string $sheetPrefix = ''): string
    {
        $count = count($sheets);
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        ];

        $sheetTags = '';
        $rels = '';
        foreach ($sheets as $i => $data) {
            $file = $count - $i;
            $sheetTags .= sprintf('<sheet name="Sheet%d" sheetId="%d" r:id="rId%d"/>', $i + 1, $i + 1, $i + 10);
            $rels .= sprintf('<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>', $i + 10, $file);
            $files["xl/worksheets/sheet{$file}.xml"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$sheetPrefix
                .'<worksheet xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheetData>'.$data.'</sheetData></worksheet>';
        }

        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets>'.$sheetTags.'</sheets></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';

        if ($shared !== null) {
            $items = implode('', array_map(fn (string $s): string => '<si><t xml:space="preserve">'.htmlspecialchars($s, ENT_XML1).'</t></si>', $shared));
            $files['xl/sharedStrings.xml'] = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::MAIN.'" count="'.count($shared).'" uniqueCount="'.count($shared).'">'.$items.'</sst>';
        }

        return self::zip($path, [...$files, ...$extra]);
    }

    /**
     * A sheet row of cells.
     */
    public static function row(int $r, string ...$cells): string
    {
        return '<row r="'.$r.'">'.implode('', $cells).'</row>';
    }

    /**
     * A cell with a type and a <v> value (type '' for a number).
     */
    public static function cell(string $ref, string $type, string $value): string
    {
        $t = $type === '' ? '' : ' t="'.$type.'"';

        return '<c r="'.$ref.'"'.$t.'><v>'.htmlspecialchars($value, ENT_XML1).'</v></c>';
    }

    public static function inline(string $ref, string $text): string
    {
        return '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($text, ENT_XML1).'</t></is></c>';
    }

    /**
     * @param  array<string, string>  $files
     */
    public static function zip(string $path, array $files): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the test zip.');
        }
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    /**
     * Rewrites the uncompressed size declared for every entry (local and central headers),
     * so the zip claims far more than it holds: a zip bomb's signature without its weight.
     */
    public static function declareSize(string $path, int $bytes): void
    {
        $data = (string) file_get_contents($path);
        $size = pack('V', $bytes);
        foreach (["PK\x01\x02" => 24, "PK\x03\x04" => 22] as $signature => $offset) {
            $at = 0;
            while (($at = strpos($data, $signature, $at)) !== false) {
                $data = substr_replace($data, $size, $at + $offset, 4);
                $at += 4;
            }
        }
        file_put_contents($path, $data);
    }
}
