<?php

declare(strict_types=1);

namespace Modules\Core\Media;

use finfo;
use GdImage;

/**
 * Checks an uploaded photo and re-encodes it to WebP with gd (ADR-033, ADR-041,
 * THREAT-MODEL T9). Only JPEG, PNG and WebP, sniffed from the contents. The
 * sides and the pixel count are read from the header before anything is
 * decoded. JPEG orientation is applied (exif), the long side is scaled down to
 * $maxEdge, and the WebP output keeps nothing of the original but its pixels:
 * no EXIF, comments or trailing bytes. The file name is never read.
 * (Members' PayslipImage predates this and is left as it is.)
 */
final class ImageProcessor
{
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * @throws UnreadableImage
     */
    public function process(string $path, int $maxEdge = 2000, int $minEdge = 300, int $maxPixels = 40_000_000, int $quality = 80): ProcessedImage
    {
        $image = $this->scale($this->load($path, $minEdge, $maxPixels), $maxEdge);

        return $this->encode($image, $quality);
    }

    /**
     * A square WebP of $size px (S4.18, logos): the centre square of the photo, scaled to $size (never up).
     *
     * @throws UnreadableImage
     */
    public function square(string $path, int $size, int $minEdge = 128, int $maxPixels = 40_000_000, int $quality = 85): ProcessedImage
    {
        $image = $this->load($path, $minEdge, $maxPixels);
        $width = imagesx($image);
        $height = imagesy($image);
        $edge = min($width, $height);
        $target = max(1, min($size, $edge));

        $square = imagecreatetruecolor($target, $target);
        if (! $square instanceof GdImage) {
            throw new UnreadableImage(UnreadableImage::UNREADABLE);
        }
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, (int) imagecolorallocatealpha($square, 0, 0, 0, 127));
        imagecopyresampled($square, $image, 0, 0, intdiv($width - $edge, 2), intdiv($height - $edge, 2), $target, $target, $edge, $edge);

        return $this->encode($square, $quality);
    }

    /**
     * Reads, checks and decodes the photo, applying a JPEG's orientation.
     *
     * @throws UnreadableImage
     */
    private function load(string $path, int $minEdge, int $maxPixels): GdImage
    {
        if (! is_file($path)) {
            throw new UnreadableImage(UnreadableImage::UNREADABLE);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, self::TYPES, true)) {
            throw new UnreadableImage(UnreadableImage::NOT_IMAGE);
        }

        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new UnreadableImage(UnreadableImage::UNREADABLE);
        }
        if ($size[0] < $minEdge || $size[1] < $minEdge) {
            throw new UnreadableImage(UnreadableImage::TOO_SMALL);
        }
        if ($maxPixels < $size[0] * $size[1]) {
            throw new UnreadableImage(UnreadableImage::TOO_MANY_PIXELS);
        }

        $contents = (string) file_get_contents($path);
        $image = $contents === '' ? false : @imagecreatefromstring($contents);
        unset($contents);
        if (! $image instanceof GdImage) {
            throw new UnreadableImage(UnreadableImage::UNREADABLE);
        }

        if ($mime === 'image/jpeg') {
            $image = $this->orient($image, $path);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    /**
     * @throws UnreadableImage
     */
    private function encode(GdImage $image, int $quality): ProcessedImage
    {
        ob_start();
        $encoded = imagewebp($image, null, $quality);
        $bytes = (string) ob_get_clean();
        if (! $encoded || $bytes === '') {
            throw new UnreadableImage(UnreadableImage::UNREADABLE);
        }

        return new ProcessedImage($bytes, imagesx($image), imagesy($image));
    }

    /**
     * Turns the pixels the way the camera's orientation tag says. Without the exif
     * extension the photo is kept as stored.
     */
    private function orient(GdImage $image, string $path): GdImage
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
        $flip = static function (GdImage $from, int $mode): GdImage {
            imageflip($from, $mode);

            return $from;
        };

        return match ($orientation) {
            2 => $flip($image, IMG_FLIP_HORIZONTAL),
            3 => $turn($image, 180),
            4 => $flip($image, IMG_FLIP_VERTICAL),
            5 => $flip($turn($image, 270), IMG_FLIP_HORIZONTAL),
            6 => $turn($image, 270),
            7 => $flip($turn($image, 90), IMG_FLIP_HORIZONTAL),
            8 => $turn($image, 90),
            default => $image,
        };
    }

    /**
     * Scales the image down so its long side is at most $maxEdge.
     */
    private function scale(GdImage $image, int $maxEdge): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $long = max($width, $height);
        if ($long <= $maxEdge) {
            return $image;
        }

        $scaled = imagescale($image, max(1, (int) round($width * $maxEdge / $long)), max(1, (int) round($height * $maxEdge / $long)), IMG_BICUBIC);

        return $scaled instanceof GdImage ? $scaled : $image;
    }
}
