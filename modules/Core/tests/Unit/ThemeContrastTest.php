<?php

declare(strict_types=1);

use Modules\Core\Theme\Contrast;

/**
 * The contrast table of the reference prototype ("Tokens and components"), with the
 * prototype's short names: `brand` is --color-link, the rest take the --color- prefix.
 */
const THEME_CONTRAST_PAIRS = [
    ['ink', 'bg', 4.5], ['ink-2', 'bg', 4.5], ['ink-2', 'primary-soft', 4.5], ['ink-3', 'surface', 4.5],
    ['on-primary', 'primary', 4.5], ['brand', 'surface', 4.5], ['brand', 'primary-tint', 4.5], ['on-accent', 'accent', 4.5],
    ['accent-ink', 'accent-soft', 4.5], ['success', 'success-soft', 4.5], ['success', 'surface', 4.5], ['danger', 'danger-soft', 4.5],
    ['on-danger', 'danger', 4.5], ['warning', 'warning-soft', 4.5], ['info', 'info-soft', 4.5], ['line-strong', 'surface', 3],
    ['line-strong', 'bg', 3], ['focus', 'surface', 3], ['focus', 'bg', 3],
];

/**
 * @return array<string, string> token name (without --color-) => hex
 */
function themeTokens(string $selectorPattern): array
{
    $css = (string) file_get_contents(dirname(__DIR__, 4).'/resources/css/tokens.css');
    preg_match($selectorPattern, $css, $block);
    expect($block)->not->toBeEmpty();
    preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9A-Fa-f]{6});/', $block[1], $matches, PREG_SET_ORDER);

    $tokens = [];
    foreach ($matches as [, $name, $hex]) {
        $tokens[$name] = $hex;
    }

    return $tokens;
}

function themeCheckPairs(array $tokens): void
{
    foreach (THEME_CONTRAST_PAIRS as [$fg, $bg, $needs]) {
        $fg = $fg === 'brand' ? 'link' : $fg;
        $bg = $bg === 'brand' ? 'link' : $bg;
        expect($tokens)->toHaveKeys([$fg, $bg]);
        $ratio = Contrast::ratio($tokens[$fg], $tokens[$bg]);
        expect($ratio)->toBeGreaterThanOrEqual($needs, "--color-{$fg} on --color-{$bg} is ".round($ratio, 2).":1, needs {$needs}:1");
    }
}

it('passes every prototype pair with the default light tokens', function () {
    themeCheckPairs(themeTokens('/@theme static \{(.*?)\n\}/s'));
});

it('passes every prototype pair with the default dark tokens', function () {
    themeCheckPairs(themeTokens('/:root\[data-theme="dark"\] \{(.*?)\n\}/s'));
});

it('uses the same dark tokens for the auto theme on a dark device', function () {
    expect(themeTokens('/@media \\(prefers-color-scheme: dark\\) \\{\\s*:root\\[data-theme="auto"\\] \\{(.*?)\\n    \\}/s'))
        ->toBe(themeTokens('/:root\\[data-theme="dark"\\] \\{(.*?)\\n\\}/s'));
});
