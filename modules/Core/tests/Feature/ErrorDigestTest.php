<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Errors\ErrorRecorder;
use Modules\Core\Errors\SendErrorDigest;
use Modules\Core\Errors\SystemError;
use Modules\Core\Notifications\ErrorDigest;

it('emails staff who see system health when there are new errors', function () {
    Notification::fake();
    $watcher = $this->staff(['core.health.view']);
    $other = $this->staff(['core.settings.view']);
    app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', 1);

    (new SendErrorDigest)->handle();

    Notification::assertSentTo($watcher, ErrorDigest::class, fn (ErrorDigest $n): bool => count($n->groups) === 1 && $n->groups[0]['reopened'] === false);
    Notification::assertNotSentTo($other, ErrorDigest::class);
});

it('includes groups that came back after being fixed', function () {
    Notification::fake();
    $watcher = $this->staff(['core.health.view']);
    app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', 1);
    SystemError::query()->update(['first_seen_at' => now()->subDays(3), 'resolved_at' => now()->subDays(2)]);
    app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', 1);

    (new SendErrorDigest)->handle();

    Notification::assertSentTo($watcher, ErrorDigest::class, fn (ErrorDigest $n): bool => $n->groups[0]['reopened'] === true);
});

it('sends nothing when there are no new errors', function () {
    Notification::fake();
    $this->staff(['core.health.view']);
    app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', 1);
    SystemError::query()->update(['first_seen_at' => now()->subDays(3)]);

    (new SendErrorDigest)->handle();

    Notification::assertNothingSent();
});

it('sends nothing when the digest is turned off', function () {
    Notification::fake();
    $this->staff(['core.health.view']);
    app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', 1);
    app(UpdateSetting::class)->handle('system', 'core.errors.digest_enabled', false);

    (new SendErrorDigest)->handle();

    Notification::assertNothingSent();
});
