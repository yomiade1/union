<?php

declare(strict_types=1);

namespace Modules\Core\Tabular;

use RuntimeException;

/**
 * The table file could not be read (missing, binary, broken). The message never
 * holds file contents.
 */
final class UnreadableTable extends RuntimeException {}
