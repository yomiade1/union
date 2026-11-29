<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Core\Media\StorePrivateFile;

beforeEach(function () {
    Storage::fake('local');
});

function storeMedia(string $purpose, ?CarbonImmutable $expiresAt): Media
{
    return app(StorePrivateFile::class)->handle('x', 'text/csv', 'csv', $purpose, null, $expiresAt);
}

it('deletes expired files and rows and keeps the rest', function () {
    $now = CarbonImmutable::now();
    $expired = storeMedia(MediaPurpose::MEMBER_LIST, $now->subMinute());
    $due = storeMedia(MediaPurpose::PAYSLIP, $now);
    $later = storeMedia(MediaPurpose::MEMBER_LIST, $now->addDay());
    $forever = storeMedia(MediaPurpose::DATA_EXPORT, null);

    (new PurgeExpiredMedia)->handle();

    expect(Media::query()->orderBy('id')->pluck('id')->all())->toBe([$later->id, $forever->id]);
    Storage::disk('local')->assertMissing($expired->path);
    Storage::disk('local')->assertMissing($due->path);
    Storage::disk('local')->assertExists($later->path);
    Storage::disk('local')->assertExists($forever->path);
});

it('does not fail when the file is already gone, and can run twice', function () {
    $media = storeMedia(MediaPurpose::PAYSLIP, CarbonImmutable::now()->subDay());
    Storage::disk('local')->delete($media->path);

    (new PurgeExpiredMedia)->handle();
    (new PurgeExpiredMedia)->handle();

    expect(Media::query()->count())->toBe(0);
});

it('logs counts per purpose and no paths', function () {
    $past = CarbonImmutable::now()->subHour();
    storeMedia(MediaPurpose::MEMBER_LIST, $past);
    storeMedia(MediaPurpose::MEMBER_LIST, $past);
    $payslip = storeMedia(MediaPurpose::PAYSLIP, $past);
    Log::spy();

    (new PurgeExpiredMedia)->handle();

    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context) use ($payslip): bool {
        return $message === 'media.purged'
            && $context === ['count' => 3, 'purposes' => ['member_list' => 2, 'payslip' => 1]]
            && ! str_contains((string) json_encode($context), $payslip->ulid);
    });
});

it('runs daily at 02:10 Lagos time on the bulk queue', function () {
    expect((new PurgeExpiredMedia)->queue)->toBe('bulk');

    $this->artisan('schedule:list')->expectsOutputToContain('PurgeExpiredMedia');

    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, 'PurgeExpiredMedia'));
    expect($event?->expression)->toBe('10 2 * * *')
        ->and($event?->timezone)->toBe('Africa/Lagos')
        ->and($event?->onOneServer)->toBeTrue();
});
