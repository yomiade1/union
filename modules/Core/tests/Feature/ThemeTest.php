<?php

declare(strict_types=1);

use App\Providers\Filament\AdminPanelProvider;
use App\Support\Settings\InvalidSettingValue;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Panels\Admin\Pages\ThemePage;
use Modules\Core\Theme\Colour;
use Modules\Core\Theme\Contrast;
use Modules\Core\Theme\ThemeCss;

function themeCss(): string
{
    return app(ThemeCss::class)->render();
}

it('outputs no overrides for the default theme', function () {
    expect(themeCss())->toBe('')
        ->and(ThemeCss::tokens(ThemeCss::DEFAULTS))->toBe(['light' => [], 'dark' => []]);
});

it('outputs a changed accent with its worked-out soft, ink and on- colours', function () {
    app(UpdateSetting::class)->handle('system', 'theme.accent', '#2E8540');

    $soft = Colour::mix('#FFFFFF', '#2E8540', 0.35);
    $ink = Colour::mix('#2E8540', '#000000', 0.65);
    $css = themeCss();

    expect($css)->toContain('--color-accent:#2E8540;')
        ->toContain('--color-accent-soft:'.$soft.';')
        ->toContain('--color-accent-ink:'.(Contrast::ratio($ink, $soft) < 4.5 ? '#101A2E' : $ink).';')
        ->toContain('--color-on-accent:'.Contrast::best('#2E8540', ThemeCss::ON_CANDIDATES).';')
        ->toContain(':root[data-theme="dark"]{--color-accent:#2E8540;')
        ->not->toContain('--color-primary:')
        ->not->toContain('--color-success')
        ->not->toContain('--color-focus');
});

it('works out the primary family and follows it with the panel when its text is white', function () {
    $tokens = ThemeCss::tokens(['theme.primary' => '#7A1F5C'])['light'];

    expect($tokens['--color-primary'])->toBe('#7A1F5C')
        ->and($tokens['--color-on-primary'])->toBe('#FFFFFF')
        ->and($tokens['--color-primary-strong'])->toBe(Colour::mix('#7A1F5C', '#000000', 0.40))
        ->and($tokens['--color-primary-soft'])->toBe(Colour::mix('#FFFFFF', '#7A1F5C', 0.12))
        ->and($tokens['--color-primary-tint'])->toBe(Colour::mix('#FFFFFF', '#7A1F5C', 0.07))
        ->and($tokens['--color-panel'])->toBe('#7A1F5C');

    $light = ThemeCss::tokens(['theme.primary' => '#9FD3FF'])['light'];
    expect($light['--color-on-primary'])->toBe('#14213D')
        ->and($light)->not->toHaveKey('--color-panel');
});

it('scales the radius tokens', function () {
    expect(ThemeCss::tokens(['theme.radius' => 16])['light'])->toBe([
        '--radius' => '1rem',
        '--radius-sm' => '0.625rem',
        '--radius-lg' => '1.1875rem',
        '--radius-xl' => '1.8125rem',
    ]);
});

it('rejects a mid-grey primary that no text colour can be read on', function () {
    app(UpdateSetting::class)->handle('system', 'theme.primary', '#777777');
})->throws(InvalidSettingValue::class);

it('rejects a low-contrast link', function () {
    app(UpdateSetting::class)->handle('system', 'theme.link', '#7FA2FF');
})->throws(InvalidSettingValue::class);

it('rejects a radius outside 6 to 16', function (int $radius) {
    expect(fn () => app(UpdateSetting::class)->handle('system', 'theme.radius', $radius))->toThrow(InvalidSettingValue::class);
})->with([5, 17]);

it('uses the theme primary in the admin panel', function () {
    expect(AdminPanelProvider::primary())->toBe('#14213D');

    app(UpdateSetting::class)->handle('system', 'theme.primary', '#7A1F5C');
    expect(AdminPanelProvider::primary())->toBe('#7A1F5C');

    $this->asStaff();
    $this->get('/admin')->assertOk();
    $colours = Filament::getPanel('admin')->getColors();
    expect($colours['primary'])->toBe(Color::hex('#7A1F5C'));
});

it('puts the rail and highlighter colours in the panel head with the nonce', function () {
    app(UpdateSetting::class)->handle('system', 'theme.accent', '#2E8540');
    $this->asStaff();

    $html = (string) $this->get('/admin')->assertOk()->getContent();
    expect($html)->toMatch('/<style nonce="[^"]+">:root\{--app-accent:#2E8540;/');
});

it('outputs no font rule for the system font and the Inter faces for inter', function () {
    expect(themeCss())->not->toContain('@font-face');
    $this->get('/')->assertOk()->assertDontSee('@font-face', false)->assertDontSee('woff2', false);

    app(UpdateSetting::class)->handle('system', 'theme.font', 'inter');
    $css = themeCss();

    expect(substr_count($css, '@font-face'))->toBe(3)
        ->and($css)->toContain('inter-latin-wght-normal.woff2')
        ->toContain('inter-latin-ext-wght-normal.woff2')
        ->toContain('inter-vietnamese-wght-normal.woff2')
        ->toContain('unicode-range:U+0100-02AF')
        ->toContain('--font-sans:"Inter Variable"');
    $this->get('/')->assertOk()->assertSee('@font-face', false);
});

it('outputs the theme after the stylesheet in a nonce\'d style tag', function () {
    app(UpdateSetting::class)->handle('system', 'theme.accent', '#2E8540');

    $response = $this->get('/')->assertOk();
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);

    $response->assertSee('<style nonce="'.$nonce[1].'">:root{--color-accent:#2E8540;', false);
});

it('sets data-theme from the default mode, and the member cookie wins', function () {
    $this->get('/')->assertSee('data-theme="auto"', false);

    app(UpdateSetting::class)->handle('system', 'theme.default_mode', 'dark');
    $this->get('/')->assertSee('data-theme="dark"', false);

    $this->withUnencryptedCookie('theme', 'light')->get('/')->assertSee('data-theme="light"', false);
    $this->withUnencryptedCookie('theme', 'pink')->get('/')->assertSee('data-theme="dark"', false);
});

it('needs core.theme.manage for the theme page', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.brand.manage']);
    $this->get('/admin/theme')->assertForbidden();

    $this->asStaff(['core.theme.manage']);
    $this->get('/admin/theme')->assertOk()->assertSee('Highlighter colour')->assertSee('Preview')->assertSee('data-help="core.admin.theme"', false);
});

it('saves the theme from the page and shows the contrast in words', function () {
    $this->asStaff(['core.theme.manage']);

    Livewire::test(ThemePage::class)
        ->assertSee('Passes (needs 4.5 to 1)')
        ->fillForm(['theme__accent' => '#2e8540'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(setting('theme.accent'))->toBe('#2E8540');
});

it('refuses a colour that is too hard to read on the page', function () {
    $this->asStaff(['core.theme.manage']);

    Livewire::test(ThemePage::class)
        ->fillForm(['theme__primary' => '#777777'])
        ->assertSee('Too low (needs 4.5 to 1)')
        ->call('save')
        ->assertHasFormErrors(['theme__primary']);

    expect(setting('theme.primary'))->toBe('#14213D');
});

it('keeps theme settings off the generic Core settings page', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.theme.manage']);

    $this->get('/admin/settings/core')->assertOk()->assertDontSee('Highlighter colour');
});
