<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;

it('builds the manifest from brand and theme settings', function () {
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Workers Plus');
    app(UpdateSetting::class)->handle('system', 'brand.short_name', 'WPlus');
    app(UpdateSetting::class)->handle('system', 'theme.primary', '#0B5D3B');

    $response = $this->get('/manifest.webmanifest')->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json');
    expect($response->headers->get('Cache-Control'))->toContain('max-age=300')->toContain('public');

    $json = json_decode((string) $response->getContent(), true);
    expect($json)->toMatchArray([
        'name' => 'Workers Plus',
        'short_name' => 'WPlus',
        'start_url' => '/app',
        'scope' => '/',
        'display' => 'standalone',
        'lang' => 'en-NG',
        'background_color' => '#F5F2EA',
        'theme_color' => '#0B5D3B',
    ])->and($json['icons'])->toBe([
        ['src' => '/app-icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
    ]);
});

it('shows a brand rename at once', function () {
    $this->get('/manifest.webmanifest')->assertJsonPath('name', brand('name'));

    app(UpdateSetting::class)->handle('system', 'brand.name', 'Renamed Union App');

    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Renamed Union App');
});

it('lists the PNG icons only when a logo is set', function () {
    Storage::fake('public');
    Storage::disk('public')->put('settings/logo.png', UploadedFile::fake()->image('logo.png', 300, 300)->getContent());
    app(UpdateSetting::class)->handle('system', 'brand.logo', 'settings/logo.png');

    $icons = $this->get('/manifest.webmanifest')->json('icons');

    expect(array_column($icons, 'src'))->toBe(['/app-icon.svg', '/app-icon-192.png', '/app-icon-512.png'])
        ->and($icons[1])->toMatchArray(['sizes' => '192x192', 'type' => 'image/png']);
});

it('is reachable before setup', function () {
    $this->notInstalled();

    $this->get('/manifest.webmanifest')->assertOk();
    $this->get('/app-icon.svg')->assertOk();
    $this->get('/sw.js')->assertOk();
    $this->get('/offline')->assertOk();
    $this->get('/welcome')->assertRedirect('/install');
});

it('links the manifest, theme colour and icon from every page', function () {
    $this->get('/welcome')->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<meta name="theme-color" content="#14213D">', false)
        ->assertSee('<link rel="icon" href="/app-icon.svg" type="image/svg+xml">', false)
        ->assertDontSee('apple-touch-icon', false);
});
