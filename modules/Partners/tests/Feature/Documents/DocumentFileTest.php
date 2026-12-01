<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Support\DocumentFile;

function documentFormats(): array
{
    return ['pdf', 'jpeg', 'png', 'webp'];
}

function refusedReason(Closure $make): ?string
{
    try {
        $make();
    } catch (DocumentRefused $e) {
        return $e->reason;
    }

    return null;
}

it('keeps a PDF byte for byte', function () {
    $upload = $this->documentUpload('pdf', 50);
    $bytes = (string) file_get_contents((string) $upload->getRealPath());

    $file = DocumentFile::fromUpload($upload, documentFormats(), 5);

    expect($file->contents)->toBe($bytes)
        ->and($file->mime)->toBe('application/pdf')
        ->and($file->extension)->toBe('pdf')
        ->and($file->width)->toBeNull();
});

it('refuses a file named .pdf that holds HTML', function () {
    $upload = UploadedFile::fake()->createWithContent('licence.pdf', '<!doctype html><html><body><script>alert(1)</script></body></html>');

    expect(refusedReason(fn () => DocumentFile::fromUpload($upload, documentFormats(), 5)))->toBe(DocumentRefused::NOT_ALLOWED);
});

it('refuses SVG, HEIC and zip files', function (string $name, string $contents) {
    $upload = UploadedFile::fake()->createWithContent($name, $contents);

    expect(refusedReason(fn () => DocumentFile::fromUpload($upload, documentFormats(), 5)))->toBe(DocumentRefused::NOT_ALLOWED);
})->with([
    'svg' => ['logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="400" height="400"/></svg>'],
    'heic' => ['photo.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x00", 200)],
    'zip' => ['docs.zip', "PK\x03\x04\x14\x00\x00\x00\x08\x00".str_repeat("\x00", 200)],
]);

it('re-encodes a photo to WebP', function () {
    $file = DocumentFile::fromUpload($this->documentUpload('jpeg'), documentFormats(), 5);

    expect($file->mime)->toBe('image/webp')
        ->and($file->extension)->toBe('webp')
        ->and(substr($file->contents, 8, 4))->toBe('WEBP')
        ->and([$file->width, $file->height])->toBe([1200, 1600]);
});

it('refuses a type the requirement does not take', function () {
    expect(refusedReason(fn () => DocumentFile::fromUpload($this->documentUpload('png'), ['pdf'], 5)))->toBe(DocumentRefused::NOT_ALLOWED)
        ->and(refusedReason(fn () => DocumentFile::fromUpload($this->documentUpload('pdf'), ['jpeg', 'png'], 5)))->toBe(DocumentRefused::NOT_ALLOWED);
});

it('refuses a file over the size limit, with the limit in the message', function () {
    try {
        DocumentFile::fromUpload($this->documentUpload('pdf', 1100), documentFormats(), 1);
        $this->fail('Expected the file to be refused.');
    } catch (DocumentRefused $e) {
        expect($e->reason)->toBe(DocumentRefused::TOO_LARGE)
            ->and($e->message())->toBe('The file is too large. Upload a file under 1 MB.');
    }
});

it('refuses a photo too small to read', function () {
    $upload = UploadedFile::fake()->image('small.jpg', 200, 200);

    expect(refusedReason(fn () => DocumentFile::fromUpload($upload, documentFormats(), 5)))->toBe(DocumentRefused::TOO_SMALL);
});
