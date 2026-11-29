<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use Generator;

/**
 * Reads a member list file row by row without loading it into memory. Cells are
 * UTF-8, trimmed, free of control characters and cut to the reader's limits.
 * A file that cannot be read throws UnreadableList.
 */
interface ListReader
{
    /**
     * The first row and up to $rows rows after it (blank rows skipped).
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     *
     * @throws UnreadableList
     */
    public function preview(string $path, int $rows = 5): array;

    /**
     * Every non-blank row, keyed by its 1-based row number in the file.
     *
     * @return Generator<int, list<string>>
     *
     * @throws UnreadableList
     */
    public function rows(string $path): Generator;
}
