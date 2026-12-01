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

/**
 * The panel theme's nav badges (resources/css/filament/admin/theme.css) use the accent
 * pair, which Tokens checks for any owner colours, so the count reads on the rail and on
 * the highlighted item in both themes.
 */
it('gives panel nav badges the accent pair on the rail and on the active item', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 4).'/resources/css/filament/admin/theme.css');

    $rule = function (string $selector) use ($css): string {
        preg_match('/^'.preg_quote($selector, '/').'\s*\{(.*?)\}/ms', $css, $m);
        expect($m)->not->toBeEmpty("missing rule {$selector}");

        return $m[1];
    };

    $rail = $rule('.fi-sidebar .fi-sidebar-item-badge-ctn .fi-badge');
    expect($rail)->toContain('background: var(--app-accent)')
        ->toContain('color: var(--app-on-accent)');

    $active = $rule('.fi-sidebar .fi-sidebar-item.fi-active .fi-sidebar-item-badge-ctn .fi-badge');
    expect($active)->toContain('background: var(--app-on-accent)')
        ->toContain('color: var(--app-accent)');

    preg_match('/--app-accent:\s*(#[0-9A-Fa-f]{6});/', $css, $accent);
    preg_match('/--app-on-accent:\s*(#[0-9A-Fa-f]{6});/', $css, $onAccent);
    expect(Contrast::ratio($onAccent[1], $accent[1]))->toBeGreaterThanOrEqual(4.5);
});

/**
 * The tenant menu sits on the rail in the union and partner portals (S4.04 walk: Filament's
 * near-black name was unreadable on the navy rail in the light theme).
 */
it('gives the tenant menu on the rail the panel text colours', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 4).'/resources/css/filament/admin/theme.css');

    preg_match('/^\.fi-sidebar \.fi-tenant-menu-trigger-tenant-name\s*\{(.*?)\}/ms', $css, $name);
    preg_match('/^\.fi-sidebar \.fi-tenant-menu-trigger-current-tenant-label,\s*\.fi-sidebar \.fi-tenant-menu-trigger > \.fi-icon\s*\{(.*?)\}/ms', $css, $label);

    expect($name[1] ?? '')->toContain('color: var(--app-on-panel)')
        ->and($label[1] ?? '')->toContain('color: var(--app-on-panel-2)');
});
