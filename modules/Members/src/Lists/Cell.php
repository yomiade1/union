<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

/**
 * One list cell as every reader returns it: UTF-8, CRLF made LF, control,
 * format and private-use characters (zero-width, bidi overrides) removed, line
 * breaks kept, trimmed, at most MAX characters.
 */
final class Cell
{
    public const int MAX = 200;

    public static function clean(string $value): string
    {
        $value = str_replace("\r\n", "\n", $value);
        $value = (string) preg_replace('/[^\P{C}\n]/u', '', $value);

        return mb_substr(trim($value), 0, self::MAX);
    }
}
