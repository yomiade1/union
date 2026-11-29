<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use RuntimeException;

/**
 * The list file could not be read (missing, binary, broken). The message never
 * holds file contents.
 */
final class UnreadableList extends RuntimeException {}
