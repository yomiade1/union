<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Modules\Core\Settings\Schema;
use ResourceBundle;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language for the request: the signed-in user's choice, then the
 * `locale` cookie, then the browser's Accept-Language, then core.default_locale.
 * Only locales in core.locales are used.
 */
final class SetLocale
{
    public const string COOKIE = 'locale';

    /** The `<html lang>` value for each locale. */
    public const array HTML_LANG = ['en' => 'en-NG', 'pcm' => 'pcm', 'ha' => 'ha', 'yo' => 'yo', 'ig' => 'ig'];

    public function handle(Request $request, Closure $next): Response
    {
        self::apply(self::resolve($request));

        return $next($request);
    }

    /**
     * @return list<string>
     */
    public static function allowed(): array
    {
        $allowed = setting('core.locales');
        $allowed = is_array($allowed) ? array_values(array_intersect(Schema::LOCALES, $allowed)) : [];

        return $allowed === [] ? [self::default()] : $allowed;
    }

    public static function resolve(Request $request): string
    {
        $allowed = self::allowed();

        $user = $request->user();
        // Raw attributes: a strict model throws for a column it was not loaded with.
        $own = $user instanceof Model ? ($user->getAttributes()['locale'] ?? null) : null;
        if (is_string($own) && in_array($own, $allowed, true)) {
            return $own;
        }

        $cookie = $request->cookies->get(self::COOKIE);
        if (is_string($cookie) && in_array($cookie, $allowed, true)) {
            return $cookie;
        }

        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(explode('_', str_replace('-', '_', $language))[0]);
            if (in_array($primary, $allowed, true)) {
                return $primary;
            }
        }

        return in_array(self::default(), $allowed, true) ? self::default() : $allowed[0];
    }

    /**
     * Sets the app, date and number locales. Dates and numbers use English where
     * Carbon or intl has no data for the locale.
     */
    public static function apply(string $locale): void
    {
        app()->setLocale($locale);

        Carbon::setLocale($locale);
        if (Carbon::getLocale() !== $locale) {
            Carbon::setLocale('en');
        }

        Number::useLocale(self::hasIntlData($locale) ? $locale : 'en');
    }

    public static function htmlLang(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return self::HTML_LANG[$locale] ?? $locale;
    }

    private static function default(): string
    {
        $default = setting('core.default_locale');

        return is_string($default) && in_array($default, Schema::LOCALES, true) ? $default : 'en';
    }

    private static function hasIntlData(string $locale): bool
    {
        $locales = ResourceBundle::getLocales('');

        return is_array($locales) && in_array($locale, $locales, true);
    }
}
