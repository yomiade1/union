<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use finfo;
use Illuminate\Http\UploadedFile;
use Modules\Core\Media\ImageProcessor;
use Modules\Core\Media\UnreadableImage;
use Modules\Partners\Exceptions\DocumentRefused;

/**
 * A checked partner document (S4.12, ADR-041), ready to store. The size is
 * checked first, then the type is sniffed from the contents with finfo (the
 * name and the browser's type are never trusted): a PDF (which must also start
 * `%PDF-`) is kept byte for byte and never opened or rendered here; a JPEG, PNG
 * or WebP photo is re-encoded to WebP by ImageProcessor; anything else (HEIC,
 * SVG, HTML, Office files, zip) is refused.
 */
final readonly class DocumentFile
{
    public const int MAX_EDGE = 2400;

    /** Format (RequirementRules::FORMATS) => sniffed type. */
    public const array MIME = [
        'pdf' => 'application/pdf',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /** Format => what the file input's accept attribute lists. */
    private const array ACCEPT = [
        'pdf' => '.pdf,application/pdf',
        'jpeg' => '.jpg,.jpeg,image/jpeg',
        'png' => '.png,image/png',
        'webp' => '.webp,image/webp',
    ];

    public function __construct(
        public string $contents,
        public string $mime,
        public string $extension,
        public ?int $width = null,
        public ?int $height = null,
    ) {}

    /**
     * @param  list<string>  $formats  formats the task takes
     *
     * @throws DocumentRefused
     */
    public static function fromUpload(UploadedFile $file, array $formats, int $maxMb): self
    {
        $refuse = fn (string $reason): DocumentRefused => new DocumentRefused($reason, $maxMb, $formats);

        if (! $file->isValid() && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw $refuse(DocumentRefused::TOO_LARGE);
        }
        $path = (string) $file->getRealPath();
        if (! $file->isValid() || $path === '' || ! is_file($path)) {
            throw $refuse(DocumentRefused::UNREADABLE);
        }
        if ((int) $file->getSize() > $maxMb * 1024 * 1024) {
            throw $refuse(DocumentRefused::TOO_LARGE);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $format = array_search($mime, self::MIME, true);
        if (! is_string($format) || ! in_array($format, $formats, true)) {
            throw $refuse(DocumentRefused::NOT_ALLOWED);
        }

        if ($format === 'pdf') {
            $contents = (string) file_get_contents($path);
            if (! str_starts_with($contents, '%PDF-')) {
                throw $refuse(DocumentRefused::NOT_ALLOWED);
            }

            return new self($contents, 'application/pdf', 'pdf');
        }

        try {
            $image = app(ImageProcessor::class)->process($path, maxEdge: self::MAX_EDGE);
        } catch (UnreadableImage $e) {
            throw $refuse(match ($e->reason) {
                UnreadableImage::NOT_IMAGE => DocumentRefused::NOT_ALLOWED,
                UnreadableImage::TOO_SMALL => DocumentRefused::TOO_SMALL,
                default => DocumentRefused::UNREADABLE,
            });
        }

        return new self($image->contents, 'image/webp', 'webp', $image->width, $image->height);
    }

    /**
     * The formats in words for the hint and messages: "PDF, JPG or PNG".
     *
     * @param  list<string>  $formats
     */
    public static function typeNames(array $formats): string
    {
        $names = array_values(array_map(fn (string $format): string => (string) __('partners.documents.types.'.$format), array_intersect(array_keys(self::MIME), $formats)));
        if (count($names) < 2) {
            return $names[0] ?? '';
        }
        $last = array_pop($names);

        return __('partners.documents.list', ['items' => implode(', ', $names), 'last' => $last]);
    }

    /**
     * The file input's accept attribute for these formats.
     *
     * @param  list<string>  $formats
     */
    public static function accept(array $formats): string
    {
        return implode(',', array_map(fn (string $format): string => self::ACCEPT[$format], array_values(array_intersect(array_keys(self::ACCEPT), $formats))));
    }
}
