<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use php_user_filter;

/**
 * A read filter for a zip entry's stream that fails once more bytes come out
 * than the entry declared (libzip does not stop at the declared size, so a
 * lying entry could otherwise unpack without bound). Params: the byte limit.
 */
final class ZipEntryLimit extends php_user_filter
{
    public const string NAME = 'members.zip_entry_limit';

    private int $seen = 0;

    public static function register(): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     * @param  int  $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $limit = is_int($this->params) ? $this->params : 0;

        while ($bucket = stream_bucket_make_writeable($in)) {
            $this->seen += $bucket->datalen;
            if ($this->seen > $limit) {
                return PSFS_ERR_FATAL;
            }
            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        return PSFS_PASS_ON;
    }
}
