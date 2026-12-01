<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\User;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

it('stores the file under purpose, year, month and ulid on the private disk', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'UTC'));

    $media = app(StorePrivateFile::class)->handle('staff,surname', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    expect($media->disk)->toBe(Media::PRIVATE_DISK)
        ->and($media->path)->toBe("member_list/2026/12/{$media->ulid}.csv")
        ->and($media->visibility)->toBe('private');
    Storage::disk('local')->assertExists($media->path);
    expect(Storage::disk('local')->get($media->path))->toBe('staff,surname')
        ->and($media->contents())->toBe('staff,surname');
});

it('never uses the client file name', function () {
    $media = app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    expect(Storage::disk('local')->allFiles())->toBe([$media->path])
        ->and(basename($media->path))->toMatch('/^[0-9a-hjkmnp-tv-z]{26}\.csv$/');
});

it('records owner, purpose, size, mime, dimensions and expiry', function () {
    $owner = User::factory()->create();
    $expires = CarbonImmutable::now()->addDays(30)->startOfSecond();

    $media = app(StorePrivateFile::class)->handle('abcdef', 'image/webp', 'webp', MediaPurpose::PAYSLIP, $owner, $expires, 1200, 1600);

    $row = Media::query()->sole();
    expect($row->is($media))->toBeTrue()
        ->and($row->owner_type)->toBe($owner->getMorphClass())
        ->and($row->owner_id)->toBe($owner->id)
        ->and($row->owner?->is($owner))->toBeTrue()
        ->and($row->purpose)->toBe('payslip')
        ->and($row->size)->toBe(6)
        ->and($row->mime)->toBe('image/webp')
        ->and($row->width)->toBe(1200)
        ->and($row->height)->toBe(1600)
        ->and($row->expires_at?->equalTo($expires))->toBeTrue();
});

it('leaves the public disk untouched', function () {
    app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('removes the file when the row cannot be saved', function () {
    expect(fn () => app(StorePrivateFile::class)->handle('x', str_repeat('m', 101), 'csv', MediaPurpose::MEMBER_LIST))->toThrow(Illuminate\Database\QueryException::class);

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(Media::query()->count())->toBe(0);
});

it('only moves an expiry sooner', function () {
    $media = app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);
    $soon = CarbonImmutable::now()->addDay()->startOfSecond();

    $media->expireAt($soon);
    $media->expireAt($soon->addDays(5));

    expect($media->fresh()?->expires_at?->equalTo($soon))->toBeTrue();
});

it('deletes its file', function () {
    $media = app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', MediaPurpose::MEMBER_LIST);

    $media->deleteFile();
    $media->deleteFile();

    Storage::disk('local')->assertMissing($media->path);
});
