<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Modules\Members\Exceptions\PayslipRefused;
use Modules\Members\Support\PayslipImage;

/**
 * A JPEG made with gd with an EXIF block (APP1) put in after the start marker:
 * orientation, a camera make and a GPS latitude reference, as a phone writes them.
 */
function payslipJpegWithExif(int $width, int $height, int $orientation): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), 0xFFFFFF);
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    $make = "PhoneCamX\0";
    // TIFF header (little endian), IFD0 with Make, Orientation and a GPS IFD pointer.
    $ifd0Offset = 8;
    $entries = 3;
    $ifd0Size = 2 + $entries * 12 + 4;
    $makeOffset = $ifd0Offset + $ifd0Size;
    $gpsOffset = $makeOffset + strlen($make);
    $tiff = 'II'.pack('v', 42).pack('V', $ifd0Offset)
        .pack('v', $entries)
        .pack('vvVV', 0x010F, 2, strlen($make), $makeOffset)
        .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0)
        .pack('vvVV', 0x8825, 4, 1, $gpsOffset)
        .pack('V', 0)
        .$make
        .pack('v', 1).pack('vvV', 0x0001, 2, 2)."N\0\0\0".pack('V', 0);
    $app1 = "Exif\0\0".$tiff;
    $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

function payslipFile(string $name, string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

it('turns JPEG, PNG and WebP photos into WebP', function (string $type) {
    [$bytes, $width, $height] = PayslipImage::fromUpload($this->payslipUpload($type, 1200, 1600));

    expect((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes))->toBe('image/webp')
        ->and(substr($bytes, 0, 4))->toBe('RIFF')
        ->and(substr($bytes, 8, 4))->toBe('WEBP')
        ->and([$width, $height])->toBe([1200, 1600]);
})->with(['jpeg', 'png', 'webp']);

it('drops the EXIF data, camera and place', function () {
    $jpeg = payslipJpegWithExif(800, 600, 1);
    expect($jpeg)->toContain('Exif')->toContain('PhoneCamX');

    [$bytes] = PayslipImage::fromUpload(payslipFile('p.jpg', $jpeg));

    expect($bytes)->not->toContain('Exif')
        ->and($bytes)->not->toContain('PhoneCamX')
        ->and($bytes)->not->toContain('EXIF');
});

it('applies the JPEG orientation when the exif extension is there', function () {
    [, $width, $height] = PayslipImage::fromUpload(payslipFile('p.jpg', payslipJpegWithExif(800, 600, 6)));

    expect([$width, $height])->toBe([600, 800]);
})->skip(! function_exists('exif_read_data'), 'The exif extension is not installed.');

it('scales a large photo so its long side is 2000', function () {
    [$bytes, $width, $height] = PayslipImage::fromUpload($this->payslipUpload('jpeg', 4000, 3000));

    expect([$width, $height])->toBe([2000, 1500])
        ->and(getimagesizefromstring($bytes))->toMatchArray([0 => 2000, 1 => 1500]);
});

it('refuses a photo that is too small', function () {
    PayslipImage::fromUpload($this->payslipUpload('jpeg', 299, 800));
})->throws(PayslipRefused::class, PayslipRefused::TOO_SMALL);

it('refuses a photo with too many pixels before decoding it', function () {
    // A PNG header that claims 8000 × 6000: getimagesize reads it, nothing is decoded.
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 8000, 6000, 8, 2, 0, 0, 0)).$chunk('IDAT', '').$chunk('IEND', '');

    PayslipImage::fromUpload(payslipFile('p.png', $png));
})->throws(PayslipRefused::class, PayslipRefused::TOO_MANY_PIXELS);

it('refuses a file bigger than the setting', function () {
    PayslipImage::fromUpload(UploadedFile::fake()->create('p.jpg', 5 * 1024 + 1, 'image/jpeg'));
})->throws(PayslipRefused::class, PayslipRefused::TOO_LARGE);

it('refuses files that are not JPEG, PNG or WebP by their contents', function (string $kind) {
    $file = match ($kind) {
        'pdf' => payslipFile('payslip.jpg', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< >>\n%%EOF\n"),
        'svg' => payslipFile('payslip.png', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><script>alert(1)</script></svg>'),
        'gif' => $this->payslipUpload('gif', 800, 800),
        default => payslipFile('payslip.jpg', str_repeat("Staff no 48121, Okafor\n", 50)),
    };

    PayslipImage::fromUpload($file);
})->with(['pdf', 'svg', 'gif', 'text named .jpg'])->throws(PayslipRefused::class, PayslipRefused::NOT_IMAGE);

it('refuses a truncated JPEG as unreadable', function () {
    $upload = $this->payslipUpload('jpeg', 1200, 1600);
    $jpeg = (string) file_get_contents((string) $upload->getRealPath());
    $cut = substr($jpeg, 0, (int) strpos($jpeg, "\xFF\xDA"));

    PayslipImage::fromUpload(payslipFile('p.jpg', $cut));
})->throws(PayslipRefused::class, PayslipRefused::UNREADABLE);
