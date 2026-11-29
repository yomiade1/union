<?php

declare(strict_types=1);

namespace Modules\Core\Theme;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;

/**
 * The theme compiler (DESIGN.md §2, CONFIGURATION.md §4): turns the theme.* settings
 * into a small CSS variables block that layouts inline after the built stylesheet.
 * Only values that differ from the defaults in resources/css/tokens.css are output.
 * Meaning colours (success, danger, warning, info, focus, line-strong) are never output.
 */
final readonly class ThemeCss
{
    public const array DEFAULTS = [
        'theme.primary' => '#14213D',
        'theme.link' => '#1D42C2',
        'theme.accent' => '#FFD21F',
        'theme.radius' => 10,
        'theme.font' => 'system',
        'theme.default_mode' => 'auto',
    ];

    /** Text colours picked for primary and accent, whichever has more contrast. */
    public const array ON_CANDIDATES = ['#FFFFFF', '#14213D'];

    public const array MODES = ['auto', 'light', 'dark'];

    /** The member's own choice of light or dark, set by the themeToggle component. */
    public const string COOKIE = 'theme';

    private const string INK = '#101A2E';

    private const string SYSTEM_FONTS = 'system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans",sans-serif';

    /** @fontsource-variable/inter files copied to public/fonts by the build, with their unicode ranges. */
    private const array INTER_FILES = [
        'inter-latin-wght-normal.woff2' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+2074,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
        'inter-latin-ext-wght-normal.woff2' => 'U+0100-02AF,U+0304,U+0308,U+0329,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20CF,U+2113,U+2C60-2C7F,U+A720-A7FF',
        'inter-vietnamese-wght-normal.woff2' => 'U+0102-0103,U+0110-0111,U+0128-0129,U+0168-0169,U+01A0-01A1,U+01AF-01B0,U+0300-0301,U+0303-0304,U+0308-0309,U+0323,U+0329,U+1EA0-1EF9,U+20AB',
    ];

    public function __construct(private Cache $cache) {}

    /**
     * The CSS for the current theme settings, or an empty string for the defaults.
     */
    public function render(): string
    {
        $values = $this->values();
        $key = 'settings:v1:theme-css:'.hash('sha256', (string) json_encode($values));

        return $this->cache->rememberForever($key, fn (): string => self::css($values, asset('fonts')));
    }

    /**
     * The admin panel's rail and highlighter colours (resources/css/filament/admin/theme.css),
     * or an empty string for the defaults. Only these three: the rest of Filament keeps its own tokens.
     */
    public function panelCss(): string
    {
        $light = self::tokens($this->values())['light'];
        $vars = array_filter([
            '--app-panel' => $light['--color-panel'] ?? null,
            '--app-accent' => $light['--color-accent'] ?? null,
            '--app-on-accent' => $light['--color-on-accent'] ?? null,
        ]);
        if ($vars === []) {
            return '';
        }

        $css = ':root{'.self::declarations($vars).'}';
        if (isset($vars['--app-panel'])) {
            // The rail keeps the fixed dark-theme panel colour in Filament's dark mode.
            $css .= '.dark .fi-sidebar{--app-panel:#1B2848}';
        }

        return $css;
    }

    /**
     * light, dark or auto for <html data-theme>: the `theme` cookie, else the signed-in
     * person's saved choice (users.theme, when not null), else theme.default_mode.
     */
    public function mode(?Request $request = null): string
    {
        $cookie = $request?->cookies->get(self::COOKIE);
        if (is_string($cookie) && in_array($cookie, self::MODES, true)) {
            return $cookie;
        }

        $user = $request?->user();
        $chosen = $user instanceof User ? ($user->getAttributes()['theme'] ?? null) : null;
        if (is_string($chosen) && in_array($chosen, self::MODES, true)) {
            return $chosen;
        }

        $mode = $this->values()['theme.default_mode'];

        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : 'auto';
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = setting($key, null, $default);
        }

        return $values;
    }

    /**
     * Worked-out tokens that differ from the defaults.
     *
     * @param  array<string, mixed>  $values  theme.* settings (missing keys use the defaults)
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public static function tokens(array $values): array
    {
        $values += self::DEFAULTS;
        $light = [];
        $dark = [];

        $primary = self::colour($values['theme.primary'], self::DEFAULTS['theme.primary']);
        if ($primary !== self::DEFAULTS['theme.primary']) {
            $onPrimary = Contrast::best($primary, self::ON_CANDIDATES);
            $light['--color-primary'] = $primary;
            $light['--color-primary-strong'] = Colour::mix($primary, '#000000', 0.40);
            $light['--color-primary-soft'] = Colour::mix('#FFFFFF', $primary, 0.12);
            $light['--color-primary-tint'] = Colour::mix('#FFFFFF', $primary, 0.07);
            $light['--color-on-primary'] = $onPrimary;
            if ($onPrimary === '#FFFFFF') {
                $light['--color-panel'] = $primary;
                $light['--color-panel-strong'] = Colour::mix($primary, '#000000', 0.40);
            }
        }

        $link = self::colour($values['theme.link'], self::DEFAULTS['theme.link']);
        if ($link !== self::DEFAULTS['theme.link']) {
            $light['--color-link'] = $link;
        }

        $accent = self::colour($values['theme.accent'], self::DEFAULTS['theme.accent']);
        if ($accent !== self::DEFAULTS['theme.accent']) {
            $soft = Colour::mix('#FFFFFF', $accent, 0.35);
            $ink = Colour::mix($accent, '#000000', 0.65);
            $onAccent = Contrast::best($accent, self::ON_CANDIDATES);
            $light['--color-accent'] = $accent;
            $light['--color-accent-soft'] = $soft;
            $light['--color-accent-ink'] = Contrast::ratio($ink, $soft) < 4.5 ? self::INK : $ink;
            $light['--color-on-accent'] = $onAccent;
            // The dark palette is fixed; the highlighter and its text colour follow the owner's choice.
            $dark['--color-accent'] = $accent;
            $dark['--color-on-accent'] = $onAccent;
        }

        $radius = is_numeric($values['theme.radius']) ? (int) $values['theme.radius'] : self::DEFAULTS['theme.radius'];
        if ($radius !== self::DEFAULTS['theme.radius']) {
            $light['--radius'] = self::rem($radius);
            $light['--radius-sm'] = self::rem((int) round($radius * 0.6));
            $light['--radius-lg'] = self::rem((int) round($radius * 1.2));
            $light['--radius-xl'] = self::rem((int) round($radius * 1.8));
        }

        if ($values['theme.font'] === 'inter') {
            $light['--font-sans'] = '"Inter Variable",'.self::SYSTEM_FONTS;
        }

        return ['light' => $light, 'dark' => $dark];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function css(array $values, string $fontsUrl = '/fonts'): string
    {
        $values += self::DEFAULTS;
        $tokens = self::tokens($values);
        $css = '';

        if ($values['theme.font'] === 'inter') {
            foreach (self::INTER_FILES as $file => $range) {
                $css .= '@font-face{font-family:"Inter Variable";font-style:normal;font-display:swap;font-weight:100 900;'
                    .'src:url('.rtrim($fontsUrl, '/').'/'.$file.') format("woff2-variations");unicode-range:'.$range.'}';
            }
        }

        if ($tokens['light'] !== []) {
            $css .= ':root{'.self::declarations($tokens['light']).'}';
        }
        if ($tokens['dark'] !== []) {
            $dark = self::declarations($tokens['dark']);
            $css .= ':root[data-theme="dark"]{'.$dark.'}'
                .'@media (prefers-color-scheme:dark){:root[data-theme="auto"]{'.$dark.'}}';
        }

        return $css;
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private static function declarations(array $tokens): string
    {
        $out = '';
        foreach ($tokens as $name => $value) {
            $out .= $name.':'.$value.';';
        }

        return $out;
    }

    private static function colour(mixed $value, string $default): string
    {
        return is_string($value) && Colour::isHex($value) ? Colour::normalise($value) : $default;
    }

    private static function rem(int $px): string
    {
        return rtrim(rtrim(number_format($px / 16, 4, '.', ''), '0'), '.').'rem';
    }
}
