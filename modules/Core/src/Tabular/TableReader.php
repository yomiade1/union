<?php

declare(strict_types=1);

namespace Modules\Core\Tabular;

use Generator;

/**
 * Reads a CSV or XLSX table row by row without loading it into memory (moved
 * from Members in S4.20; member lists and partner location files). Cells are
 * UTF-8, trimmed, free of control characters and cut to the reader's limits.
 * A file that cannot be read throws UnreadableTable.
 */
interface TableReader
{
    /**
     * The first row and up to $rows rows after it (blank rows skipped).
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     *
     * @throws UnreadableTable
     */
    public function preview(string $path, int $rows = 5): array;

    /**
     * Every non-blank row, keyed by its 1-based row number in the file.
     *
     * @return Generator<int, list<string>>
     *
     * @throws UnreadableTable
     */
    public function rows(string $path): Generator;
}
