<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Core\Media\StorePrivateFile;

beforeEach(function () {
    Storage::fake('local');
});

it('sends the file as an attachment with safe headers', function () {
    $media = app(StorePrivateFile::class)->handle("a,b\n1,2\n", 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    $response = PrivateFileResponse::make($media, 'members.csv', inline: false);

    ob_start();
    $response->sendContent();
    $body = (string) ob_get_clean();

    expect($body)->toBe("a,b\n1,2\n")
        ->and($response->headers->get('Content-Type'))->toBe('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=members.csv')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; img-src 'self'; sandbox");
});

it('can send the file inline', function () {
    $media = app(StorePrivateFile::class)->handle('webp', 'image/webp', 'webp', MediaPurpose::PAYSLIP);

    $response = PrivateFileResponse::make($media, 'payslip.webp', inline: true);

    expect($response->headers->get('Content-Disposition'))->toBe('inline; filename=payslip.webp')
        ->and($response->headers->get('Content-Type'))->toBe('image/webp');
});

it('keeps the download name plain ASCII', function () {
    $media = app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    $response = PrivateFileResponse::make($media, "Ọ́lá\"\r\n/../list.csv", inline: false);

    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=Ola-list.csv');
});

it('gives the private disk no framework storage route', function () {
    expect(Illuminate\Support\Facades\Route::has('storage.local'))->toBeFalse();
    $this->get('/storage/member_list/2026/12/x.csv')->assertNotFound();
});
