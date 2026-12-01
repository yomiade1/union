<?php

declare(strict_types=1);

use Modules\Core\Tabular\UnreadableTable;
use Modules\Core\Tabular\XlsxReader;
use Tests\Support\Xlsx;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/xlsx-'.bin2hex(random_bytes(6));
    mkdir($this->dir);
    $this->path = $this->dir.'/list.xlsx';
});

afterEach(function () {
    array_map('unlink', glob($this->dir.'/*') ?: []);
    rmdir($this->dir);
});

/**
 * @return array<int, list<string>>
 */
function xlsxRows(string $path): array
{
    return iterator_to_array((new XlsxReader)->rows($path));
}

it('reads shared strings and inline strings', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::cell('A1', 's', '0'), Xlsx::cell('B1', 's', '1'))
        .Xlsx::row(2, Xlsx::inline('A2', '48121'), Xlsx::cell('B2', 's', '2'))
        // A rich text shared string: its runs are joined, phonetic hints are not.
        .Xlsx::row(3, Xlsx::cell('A3', 'str', 'PSN-77'), Xlsx::cell('B3', 's', '3')),
    ], ['Staff no', 'Surname', 'Ọlábísí'], ['xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<si><t>Staff no</t></si><si><t>Surname</t></si><si><t>Ọlábísí</t></si>'
        .'<si><r><rPr><b/></rPr><t>Oka</t></r><r><t xml:space="preserve">for </t></r><rPh sb="0" eb="1"><t>X</t></rPh></si></sst>']);

    expect(xlsxRows($this->path))->toBe([
        1 => ['Staff no', 'Surname'],
        2 => ['48121', 'Ọlábísí'],
        3 => ['PSN-77', 'Okafor'],
    ]);
});

it('keeps column positions when cells are empty or missing', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::inline('A1', 'a'), Xlsx::inline('D1', 'd'))
        .'<row r="2"><c r="B2" t="inlineStr"><is><t>b</t></is></c><c r="C2"/></row>'
        .'<row r="4"/>'
        .Xlsx::row(7, Xlsx::inline('C7', 'c')),
    ]);

    expect(xlsxRows($this->path))->toBe([
        1 => ['a', '', '', 'd'],
        2 => ['', 'b'],
        7 => ['', '', 'c'],
    ]);
});

it('writes numbers without .0 and expands scientific notation', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::cell('A1', '', '48121'), Xlsx::cell('B1', '', '48121.0'), Xlsx::cell('C1', 'n', '1.2345E+5'),
            Xlsx::cell('D1', '', '1.5'), Xlsx::cell('E1', '', '1.23456789012E+11'), Xlsx::cell('F1', '', '45291'), Xlsx::cell('G1', 'b', '1')),
    ]);

    expect(xlsxRows($this->path)[1])->toBe(['48121', '48121', '123450', '1.5', '123456789012', '45291', '1']);
});

it('uses the cached value of a formula and never the formula', function () {
    Xlsx::workbook($this->path, ['<row r="1"><c r="A1" t="str"><f>CONCAT("4","8")</f><v>48</v></c><c r="B1"><f>1+1</f><v>2</v></c></row>']);

    expect(xlsxRows($this->path))->toBe([1 => ['48', '2']]);
});

it('reads only the first sheet', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::inline('A1', 'first')),
        Xlsx::row(1, Xlsx::inline('A1', 'second')),
    ]);

    expect(xlsxRows($this->path))->toBe([1 => ['first']]);
});

it('previews the first row and five more, then stops', function () {
    $rows = '';
    foreach (range(1, 400) as $r) {
        $rows .= Xlsx::row($r, Xlsx::inline('A'.$r, "row {$r}"));
    }
    // A broken tail: a reader that went past the preview would fail on it.
    Xlsx::workbook($this->path, [$rows.'<row r="401"><c r="A401"><v>1</v></c><broken']);

    $preview = (new XlsxReader)->preview($this->path);

    expect($preview['headers'])->toBe(['row 1'])
        ->and($preview['rows'])->toBe([['row 2'], ['row 3'], ['row 4'], ['row 5'], ['row 6']]);
    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses a sheet with a DOCTYPE', function () {
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::inline('A1', '&xxe;'))],
        sheetPrefix: '<!DOCTYPE worksheet [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>');

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses a DOCTYPE in the shared strings', function () {
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::cell('A1', 's', '0'))], [], [
        'xl/sharedStrings.xml' => '<?xml version="1.0"?><!DOCTYPE sst [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>&b;</t></si></sst>',
    ]);

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses too many entries', function () {
    $extra = [];
    foreach (range(1, XlsxReader::MAX_ENTRIES) as $n) {
        $extra["xl/media/pad{$n}.txt"] = 'x';
    }
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::inline('A1', 'a'))], null, $extra);

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses an entry that declares more than the size limit', function () {
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::inline('A1', 'a'))]);
    Xlsx::declareSize($this->path, XlsxReader::MAX_ENTRY_BYTES + 1);

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses entries that together declare more than the total limit', function () {
    Xlsx::workbook($this->path, [Xlsx::row(1, Xlsx::inline('A1', 'a'))]);
    // Five entries, each under the entry limit, together over the total.
    Xlsx::declareSize($this->path, intdiv(XlsxReader::MAX_TOTAL_BYTES, 4));

    expect(XlsxReader::MAX_TOTAL_BYTES / 4)->toBeLessThan(XlsxReader::MAX_ENTRY_BYTES)
        ->and(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses a part that unpacks to more than it declares', function () {
    $rows = '';
    foreach (range(1, 50) as $r) {
        $rows .= Xlsx::row($r, Xlsx::inline('A'.$r, str_repeat('a', 100)));
    }
    Xlsx::workbook($this->path, [$rows]);
    Xlsx::declareSize($this->path, 600);

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses a file that is not a zip', function () {
    file_put_contents($this->path, "Staff no,Surname\n1,Okafor\n");

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('refuses a zip that is not a workbook', function () {
    Xlsx::zip($this->path, ['readme.txt' => 'hello']);

    expect(fn () => xlsxRows($this->path))->toThrow(UnreadableTable::class);
});

it('cuts long cells, drops control characters and keeps at most 50 columns', function () {
    Xlsx::workbook($this->path, [
        Xlsx::row(1, Xlsx::inline('A1', str_repeat('x', 300)), Xlsx::inline('B1', "Oka\u{200B}for\u{202E} "), Xlsx::inline('BA1', 'column 53')),
    ]);

    $row = xlsxRows($this->path)[1];
    expect(mb_strlen($row[0]))->toBe(200)
        ->and($row[1])->toBe('Okafor')
        ->and($row)->toHaveCount(2);
});
