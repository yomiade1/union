<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Modules\Members\Exceptions\PayslipRefused;

/**
 * Checks a payslip photo and re-encodes it to WebP with gd (SECURITY §4,
 * THREAT-MODEL T9). The type is sniffed from the contents; the sides and the
 * pixel count are read from the header before anything is decoded. Decoding and
 * encoding again drops every byte of the original that is not a pixel: EXIF
 * (GPS, camera, dates), comments and anything hidden after the image. JPEG
 * orientation is applied first when the exif extension is there. Nothing of the
 * original file is kept, and the file name is never read.
 */
final class PayslipImage
{
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const int MIN_EDGE = 300;

    public const int MAX_PIXELS = 40_000_000;

    public const int MAX_EDGE = 2000;

    public const int QUALITY = 80;

    /**
     * @return array{0: string, 1: int, 2: int} WebP bytes, width and height
     *
     * @throws PayslipRefused
     */
    public static function fromUpload(UploadedFile $file): array
    {
        $path = (string) $file->getRealPath();
        if (! $file->isValid() && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new PayslipRefused(PayslipRefused::TOO_LARGE);
        }
        if (! $file->isValid() || $path === '' || ! is_file($path)) {
            throw new PayslipRefused(PayslipRefused::UNREADABLE);
        }
        if ((int) $file->getSize() > self::maxBytes()) {
            throw new PayslipRefused(PayslipRefused::TOO_LARGE);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::TYPES, true)) {
            throw new PayslipRefused(PayslipRefused::NOT_IMAGE);
        }

        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new PayslipRefused(PayslipRefused::UNREADABLE);
        }
        if ($size[0] < self::MIN_EDGE || $size[1] < self::MIN_EDGE) {
            throw new PayslipRefused(PayslipRefused::TOO_SMALL);
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new PayslipRefused(PayslipRefused::TOO_MANY_PIXELS);
        }

        $contents = (string) file_get_contents($path);
        $image = $contents === '' ? false : @imagecreatefromstring($contents);
        unset($contents);
        if (! $image instanceof GdImage) {
            throw new PayslipRefused(PayslipRefused::UNREADABLE);
        }

        if ($mime === 'image/jpeg') {
            $image = self::orient($image, $path);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $image = self::scale($image);

        ob_start();
        $encoded = imagewebp($image, null, self::QUALITY);
        $bytes = (string) ob_get_clean();
        $width = imagesx($image);
        $height = imagesy($image);

        if (! $encoded || $bytes === '') {
            throw new PayslipRefused(PayslipRefused::UNREADABLE);
        }

        return [$bytes, $width, $height];
    }

    public static function maxMb(): int
    {
        $mb = setting('members.payslip.max_mb');

        return is_int($mb) && $mb > 0 ? $mb : 5;
    }

    private static function maxBytes(): int
    {
        return self::maxMb() * 1024 * 1024;
    }

    /**
     * Turns the pixels the way the camera's orientation tag says. Without the exif
     * extension the photo is kept as stored (it still shows, perhaps on its side).
     */
    private static function orient(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;

        $turn = static function (GdImage $from, int $angle): GdImage {
            $turned = imagerotate($from, $angle, 0);

            return $turned instanceof GdImage ? $turned : $from;
        };

        return match ($orientation) {
            2 => self::flip($image, IMG_FLIP_HORIZONTAL),
            3 => $turn($image, 180),
            4 => self::flip($image, IMG_FLIP_VERTICAL),
            5 => self::flip($turn($image, 270), IMG_FLIP_HORIZONTAL),
            6 => $turn($image, 270),
            7 => self::flip($turn($image, 90), IMG_FLIP_HORIZONTAL),
            8 => $turn($image, 90),
            default => $image,
        };
    }

    private static function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    /**
     * Scales the photo down so its long side is at most MAX_EDGE.
     */
    private static function scale(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $long = max($width, $height);
        if ($long <= self::MAX_EDGE) {
            return $image;
        }

        $newWidth = max(1, (int) round($width * self::MAX_EDGE / $long));
        $newHeight = max(1, (int) round($height * self::MAX_EDGE / $long));
        $scaled = imagescale($image, $newWidth, $newHeight, IMG_BICUBIC);
        if (! $scaled instanceof GdImage) {
            return $image;
        }

        return $scaled;
    }
}
