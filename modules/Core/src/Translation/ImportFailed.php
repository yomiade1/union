<?php

declare(strict_types=1);

namespace Modules\Core\Translation;

use RuntimeException;

/**
 * A translations file with problems. Nothing was saved. Each error is user-facing copy.
 */
final class ImportFailed extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }
}
