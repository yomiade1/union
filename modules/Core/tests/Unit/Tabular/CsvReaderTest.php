<?php

declare(strict_types=1);

use Modules\Core\Tabular\CsvReader;
use Modules\Core\Tabular\UnreadableTable;

function csvFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, $contents);

    return $path;
}

/**
 * @return array<int, list<string>>
 */
function csvRows(string $contents): array
{
    return iterator_to_array((new CsvReader)->rows(csvFile($contents)));
}

it('reads comma, semicolon and tab files', function (string $contents) {
    expect(csvRows($contents))->toBe([1 => ['Staff no', 'Surname'], 2 => ['48121', 'Okafor']]);
})->with([
    'comma' => "Staff no,Surname\n48121,Okafor\n",
    'semicolon' => "Staff no;Surname\r\n48121;Okafor\r\n",
    'tab' => "Staff no\tSurname\n48121\tOkafor",
]);

it('keeps quoted commas and line breaks inside a cell', function () {
    expect(csvRows("a,b\n\"Okafor, Jr\",\"x\ny\"\n"))->toBe([1 => ['a', 'b'], 2 => ['Okafor, Jr', "x\ny"]]);
});

it('strips a UTF-8 byte order mark', function () {
    expect(csvRows("\xEF\xBB\xBFStaff no,Surname\n1,Ade\n")[1])->toBe(['Staff no', 'Surname']);
});

it('converts Windows-1252 lines to UTF-8', function () {
    expect(csvRows("Staff no,Surname\n1,Ad\xE9\n2,Ad\xC3\xA9\n"))->toBe([
        1 => ['Staff no', 'Surname'],
        2 => ['1', 'Adé'],
        3 => ['2', 'Adé'],
    ]);
});

it('skips blank lines and keeps file row numbers', function () {
    expect(csvRows("a,b\n\n1,x\n,\n2,y\n"))->toBe([1 => ['a', 'b'], 3 => ['1', 'x'], 5 => ['2', 'y']]);
});

it('cuts long cells and extra columns', function () {
    $row = csvRows(str_repeat('x', 250).','.implode(',', range(1, 60))."\n")[1];

    expect(mb_strlen($row[0]))->toBe(CsvReader::MAX_CELL)
        ->and($row)->toHaveCount(CsvReader::MAX_COLUMNS);
});

it('removes control characters and trims cells', function () {
    expect(csvRows("  48121\x07 , Oka\x1Bfor \n")[1])->toBe(['48121', 'Okafor']);
});

it('keeps memory bounded on a very long line', function () {
    $rows = csvRows('a,b'."\n".str_repeat('q', 200_000)."\n1,2\n");

    expect(max(array_map(fn (array $row): int => max(array_map('mb_strlen', $row)), $rows)))->toBeLessThanOrEqual(CsvReader::MAX_CELL)
        ->and(end($rows))->toBe(['1', '2']);
});

it('previews the headers and 5 rows', function () {
    $lines = ['Staff no,Surname'];
    foreach (range(1, 8) as $n) {
        $lines[] = "{$n},Name{$n}";
    }

    $preview = (new CsvReader)->preview(csvFile(implode("\n", $lines)));

    expect($preview['headers'])->toBe(['Staff no', 'Surname'])
        ->and($preview['rows'])->toHaveCount(5)
        ->and($preview['rows'][4])->toBe(['5', 'Name5']);
});

it('refuses a binary file or a missing one', function () {
    expect(fn () => csvRows("\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR"))->toThrow(UnreadableTable::class)
        ->and(fn () => iterator_to_array((new CsvReader)->rows('/nowhere/list.csv')))->toThrow(UnreadableTable::class);
});
