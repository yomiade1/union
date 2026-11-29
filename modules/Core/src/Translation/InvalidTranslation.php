<?php

declare(strict_types=1);

namespace Modules\Core\Translation;

use InvalidArgumentException;

/**
 * A translation that cannot be saved. The message is user-facing copy.
 */
final class InvalidTranslation extends InvalidArgumentException
{
    public static function unknownKey(string $key): self
    {
        return new self((string) __('core.translations.errors.unknown_key', ['key' => $key]));
    }

    public static function unknownLocale(string $locale): self
    {
        return new self((string) __('core.translations.errors.unknown_locale', ['locale' => $locale]));
    }

    public static function unknownStatus(string $status): self
    {
        return new self((string) __('core.translations.errors.unknown_status', ['status' => $status]));
    }

    /**
     * @param  list<string>  $expected
     */
    public static function placeholders(string $key, array $expected): self
    {
        $list = $expected === [] ? (string) __('core.translations.errors.no_placeholders') : ':'.implode(', :', $expected);

        return new self((string) __('core.translations.errors.placeholders', ['key' => $key, 'list' => $list]));
    }
}
