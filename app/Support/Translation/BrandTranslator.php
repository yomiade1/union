<?php

declare(strict_types=1);

namespace App\Support\Translation;

use Countable;
use Illuminate\Translation\Translator;
use Throwable;

/**
 * Fills `:brand` and `:brand_short` in every line from the brand settings, so lang
 * files never hold a name. A caller that passes its own value wins.
 */
final class BrandTranslator extends Translator
{
    /** choice() reads the raw line with get() first; the caller's values apply after. */
    private bool $choosing = false;

    /**
     * @param  string  $key
     * @param  Countable|int|float|array<array-key, mixed>  $number
     * @param  array<string, mixed>  $replace
     * @param  string|null  $locale
     * @return string
     */
    public function choice($key, $number, array $replace = [], $locale = null)
    {
        $this->choosing = true;

        try {
            return parent::choice($key, $number, $replace, $locale);
        } finally {
            $this->choosing = false;
        }
    }

    /**
     * @param  string  $line
     * @param  array<string, mixed>  $replace
     * @return string
     */
    protected function makeReplacements($line, array $replace)
    {
        if ($this->choosing && $replace === []) {
            return $line;
        }

        if (stripos($line, ':brand') !== false) {
            $replace += ['brand' => self::brandValue('name')];
            $replace += ['brand_short' => self::brandValue('short_name')];
        }

        return parent::makeReplacements($line, $replace);
    }

    /**
     * Drops a group already loaded in this process, so a saved override shows at once.
     */
    public function forgetLoaded(string $locale, string $group, string $namespace = '*'): void
    {
        unset($this->loaded[$namespace][$group][$locale]);
    }

    private static function brandValue(string $key): string
    {
        try {
            $value = brand($key);
        } catch (Throwable) {
            $value = null;
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
