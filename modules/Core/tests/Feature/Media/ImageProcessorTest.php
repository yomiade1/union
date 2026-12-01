<?php

declare(strict_types=1);

use Modules\Core\Media\ImageProcessor;
use Modules\Core\Media\UnreadableImage;

/**
 * A gd JPEG with an EXIF block (APP1) after the start marker: orientation and a camera make.
 */
function processorJpegWithExif(int $width, int $height, int $orientation): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), 0xFFFFFF);
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    $make = "PhoneCamX\0";
    $ifd0Offset = 8;
    $entries = 2;
    $makeOffset = $ifd0Offset + 2 + $entries * 12 + 4;
    $tiff = 'II'.pack('v', 42).pack('V', $ifd0Offset)
        .pack('v', $entries)
        .pack('vvVV', 0x010F, 2, strlen($make), $makeOffset)
        .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0)
        .pack('V', 0)
        .$make;
    $app1 = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}

function processorFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($path, $contents);

    return $path;
}

function processorImage(string $type, int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    ob_start();
    match ($type) {
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        default => imagejpeg($image),
    };

    return processorFile((string) ob_get_clean());
}

it('turns a JPEG with an orientation upright, as WebP without the EXIF data', function () {
    $result = app(ImageProcessor::class)->process(processorFile(processorJpegWithExif(800, 600, 6)));

    expect((new finfo(FILEINFO_MIME_TYPE))->buffer($result->contents))->toBe('image/webp')
        ->and($result->contents)->not->toContain('Exif')->not->toContain('PhoneCamX')
        ->and([$result->width, $result->height])->toBe([600, 800]);
});

it('takes PNG and WebP too', function (string $type) {
    $result = app(ImageProcessor::class)->process(processorImage($type, 640, 480));

    expect(substr($result->contents, 8, 4))->toBe('WEBP')
        ->and([$result->width, $result->height])->toBe([640, 480]);
})->with(['png', 'webp']);

it('scales the long side down to the edge given', function () {
    $result = app(ImageProcessor::class)->process(processorImage('jpeg', 3000, 1500), maxEdge: 2400);

    expect([$result->width, $result->height])->toBe([2400, 1200])
        ->and(getimagesizefromstring($result->contents))->toMatchArray([0 => 2400, 1 => 1200]);
});

it('refuses an image that is too small', function () {
    app(ImageProcessor::class)->process(processorImage('jpeg', 299, 800));
})->throws(UnreadableImage::class, UnreadableImage::TOO_SMALL);

it('refuses an image with too many pixels before decoding it', function () {
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 8000, 6000, 8, 2, 0, 0, 0)).$chunk('IDAT', '').$chunk('IEND', '');

    app(ImageProcessor::class)->process(processorFile($png));
})->throws(UnreadableImage::class, UnreadableImage::TOO_MANY_PIXELS);

it('refuses what is not a JPEG, PNG or WebP by its contents', function (string $contents) {
    app(ImageProcessor::class)->process(processorFile($contents));
})->with([
    'pdf' => "%PDF-1.4\n%%EOF\n",
    'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><script>alert(1)</script></svg>',
    'text' => str_repeat("hello\n", 100),
])->throws(UnreadableImage::class, UnreadableImage::NOT_IMAGE);

it('refuses a cut-off JPEG as unreadable', function () {
    $jpeg = (string) file_get_contents(processorImage('jpeg', 1200, 1600));

    app(ImageProcessor::class)->process(processorFile(substr($jpeg, 0, (int) strpos($jpeg, "\xFF\xDA"))));
})->throws(UnreadableImage::class, UnreadableImage::UNREADABLE);
