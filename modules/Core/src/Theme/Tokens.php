<?php

declare(strict_types=1);

namespace Modules\Core\Theme;

/**
 * The colour tokens in resources/css/tokens.css with the owner's theme applied,
 * for the contrast tables in the component gallery and the theme page.
 */
final readonly class Tokens
{
    /** The prototype's contrast table: foreground, background (names without --color-), ratio needed. */
    public const array PAIRS = [
        ['ink', 'bg', 4.5], ['ink-2', 'bg', 4.5], ['ink-2', 'primary-soft', 4.5], ['ink-3', 'surface', 4.5],
        ['on-primary', 'primary', 4.5], ['link', 'surface', 4.5], ['link', 'primary-tint', 4.5], ['on-accent', 'accent', 4.5],
        ['accent-ink', 'accent-soft', 4.5], ['success', 'success-soft', 4.5], ['success', 'surface', 4.5], ['danger', 'danger-soft', 4.5],
        ['on-danger', 'danger', 4.5], ['warning', 'warning-soft', 4.5], ['info', 'info-soft', 4.5], ['line-strong', 'surface', 3.0],
        ['line-strong', 'bg', 3.0], ['focus', 'surface', 3.0], ['focus', 'bg', 3.0],
    ];

    public function __construct(private ThemeCss $theme) {}

    /**
     * @return array<string, string> name (without --color-) => hex
     */
    public function light(): array
    {
        return $this->withOverrides(self::parse('/@theme static \{(.*?)\n\}/s'), 'light');
    }

    /**
     * @return array<string, string>
     */
    public function dark(): array
    {
        return $this->withOverrides(self::parse('/:root\[data-theme="dark"\] \{(.*?)\n\}/s'), 'dark');
    }

    /**
     * @param  array<string, string>  $tokens
     * @return list<array{fg: string, bg: string, ratio: float, needs: float, pass: bool}>
     */
    public static function checks(array $tokens): array
    {
        $rows = [];
        foreach (self::PAIRS as [$fg, $bg, $needs]) {
            if (! isset($tokens[$fg], $tokens[$bg])) {
                continue;
            }
            $ratio = Contrast::ratio($tokens[$fg], $tokens[$bg]);
            $rows[] = ['fg' => $fg, 'bg' => $bg, 'ratio' => $ratio, 'needs' => $needs, 'pass' => $ratio >= $needs];
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $tokens
     * @return array<string, string>
     */
    private function withOverrides(array $tokens, string $mode): array
    {
        foreach (ThemeCss::tokens($this->theme->values())[$mode] as $name => $value) {
            if (str_starts_with($name, '--color-')) {
                $tokens[substr($name, 8)] = $value;
            }
        }

        return $tokens;
    }

    /**
     * @return array<string, string>
     */
    private static function parse(string $pattern): array
    {
        $css = (string) file_get_contents(resource_path('css/tokens.css'));
        if (preg_match($pattern, $css, $block) !== 1) {
            return [];
        }
        preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9A-Fa-f]{6});/', $block[1], $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as $match) {
            $tokens[$match[1]] = strtoupper($match[2]);
        }

        return $tokens;
    }
}
