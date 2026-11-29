<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Modules\Core\Translation\Catalogue;
use SplTempFileObject;

/**
 * Every English key as CSV for translators: `key,locale,value,status`, one row per
 * key and locale. A missing line has an empty value.
 */
final readonly class ExportTranslations
{
    public const array COLUMNS = ['key', 'locale', 'value', 'status'];

    public function __construct(private Catalogue $catalogue) {}

    /**
     * @param  list<string>|null  $locales  all locales but English when null
     */
    public function handle(?array $locales = null): string
    {
        $locales ??= array_values(array_diff(Catalogue::locales(), [Catalogue::SOURCE]));

        $file = new SplTempFileObject;
        $file->fputcsv(self::COLUMNS, ',', '"', '');
        foreach ($locales as $locale) {
            foreach ($this->catalogue->rows($locale) as $row) {
                $value = $row['status'] === 'missing' ? '' : $row['value'];
                $file->fputcsv([$row['key'], $locale, $value, $row['status']], ',', '"', '');
            }
        }

        $file->rewind();
        $csv = '';
        while (! $file->eof()) {
            $csv .= (string) $file->fgets();
        }

        return $csv;
    }
}
