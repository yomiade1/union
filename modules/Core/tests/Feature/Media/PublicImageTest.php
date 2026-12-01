<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\ImageProcessor;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Core\Media\StorePrivateFile;
use Modules\Core\Media\StorePublicImage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

function publicLogo(): Media
{
    $file = UploadedFile::fake()->image('logo.png', 600, 400);
    $path = (string) $file->getRealPath();
    $images = app(ImageProcessor::class);

    return app(StorePublicImage::class)->handle([
        '256' => $images->square($path, 256),
        '128' => $images->square($path, 128),
    ], MediaPurpose::BRAND_LOGO);
}

it('stores two variants on the public disk and one row', function () {
    $media = publicLogo();

    expect(Media::query()->count())->toBe(1)
        ->and($media->disk)->toBe('public')
        ->and($media->visibility)->toBe('public')
        ->and($media->mime)->toBe('image/webp')
        ->and($media->purpose)->toBe('brand_logo')
        ->and([$media->width, $media->height])->toBe([256, 256])
        ->and(array_map('strval', array_keys($media->variants)))->toBe(['256', '128'])
        ->and($media->path)->toBe($media->variants['256'])
        ->and($media->variants['128'])->toMatch('#^brand_logo/\d{4}/\d{2}/'.$media->ulid.'-128\.webp$#');
    Storage::disk('public')->assertExists($media->variants['256']);
    Storage::disk('public')->assertExists($media->variants['128']);
    $small = getimagesizefromstring((string) Storage::disk('public')->get($media->variants['128']));
    expect([$small[0], $small[1], $small['mime']])->toBe([128, 128, 'image/webp']);
});

it('serves a variant with a long cache, nosniff and no cookies', function () {
    // Core's default; Partners shortens it for logos of partners that are not live (BrandLogoTest).
    $this->app->instance(Modules\Core\Media\PublicImageCache::class, new Modules\Core\Media\PublicImageCache);
    $media = publicLogo();

    $response = $this->get('/m/'.$media->ulid.'/128');

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable')->toContain('public')
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->streamedContent())->toBe(Storage::disk('public')->get($media->variants['128']));
});

it('never serves private media', function () {
    $private = app(StorePrivateFile::class)->handle('secret', 'text/plain', 'txt', MediaPurpose::PAYSLIP);
    $private->forceFill(['variants' => ['128' => $private->path]])->save();

    $this->get('/m/'.$private->ulid.'/128')->assertNotFound();
});

it('answers 404 for an unknown variant or media', function () {
    $media = publicLogo();

    $this->get('/m/'.$media->ulid.'/512')->assertNotFound();
    $this->get('/m/01j0000000000000000000000a/128')->assertNotFound();
});

it('purges both files of an expired public image', function () {
    $media = publicLogo();
    $media->expireAt(CarbonImmutable::now()->subMinute());

    (new PurgeExpiredMedia)->handle();

    expect(Media::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($media->variants['256']);
    Storage::disk('public')->assertMissing($media->variants['128']);
});

it('crops the centre square and never scales up', function () {
    $file = UploadedFile::fake()->image('wide.jpg', 300, 150);
    $path = (string) $file->getRealPath();

    $square = app(ImageProcessor::class)->square($path, 256);

    expect([$square->width, $square->height])->toBe([150, 150]);
});

it('is 404 once the image has expired, even before the purge removes its files', function () {
    $media = publicLogo();
    $this->get('/m/'.$media->ulid.'/128')->assertOk();

    $media->forceFill(['expires_at' => now()->subSecond()])->save();

    $this->get('/m/'.$media->ulid.'/128')->assertNotFound();
});
