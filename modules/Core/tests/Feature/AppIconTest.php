<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;

it('draws the SVG icon with the first letter in the primary colour', function () {
    app(UpdateSetting::class)->handle('system', 'brand.short_name', 'Workers');
    app(UpdateSetting::class)->handle('system', 'theme.primary', '#0B5D3B');

    $response = $this->get('/app-icon.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $svg = (string) $response->getContent();

    expect($svg)->toContain('fill="#0B5D3B"')
        ->toContain('>W</text>')
        ->toContain('fill="#FFFFFF"');
});

it('makes 192 and 512 PNG icons from the logo and caches them', function (int $size) {
    Storage::fake('public');
    Storage::disk('public')->put('settings/logo.jpg', UploadedFile::fake()->image('logo.jpg', 400, 200)->getContent());
    app(UpdateSetting::class)->handle('system', 'brand.logo', 'settings/logo.jpg');

    $response = $this->get("/app-icon-{$size}.png")->assertOk()->assertHeader('Content-Type', 'image/png');
    $image = imagecreatefromstring((string) $response->getContent());
    expect(imagesx($image))->toBe($size)->and(imagesy($image))->toBe($size);

    $cached = 'app-icons/'.sha1('settings/logo.jpg').'-'.$size.'.png';
    Storage::disk('public')->assertExists($cached);
})->with([192, 512]);

it('answers 404 for a PNG icon without a logo, or with an unreadable one', function () {
    Storage::fake('public');
    $this->get('/app-icon-192.png')->assertNotFound();

    Storage::disk('public')->put('settings/logo.png', 'not an image');
    app(UpdateSetting::class)->handle('system', 'brand.logo', 'settings/logo.png');
    $this->get('/app-icon-192.png')->assertNotFound();

    $this->get('/app-icon-100.png')->assertNotFound();
});
