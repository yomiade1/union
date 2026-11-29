<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use Modules\Messaging\Health\SmsCheck;
use Modules\Messaging\Sms\SmsSender;

function smsHealth(): Modules\Core\Health\HealthResult
{
    return app(SmsCheck::class)->run();
}

function useTermii(?string $apiKey = 'test-key', ?string $senderId = 'Union'): void
{
    $update = app(UpdateSetting::class);
    $update->handle('system', 'messaging.sms.driver', 'termii');
    if ($senderId !== null) {
        $update->handle('system', 'messaging.sms.sender_id', $senderId);
    }
    if ($apiKey !== null) {
        $update->handle('system', 'messaging.sms.termii.api_key', $apiKey);
    }
}

it('is ok with the fake driver outside production', function () {
    $result = smsHealth();

    expect(app(SmsCheck::class)->name())->toBe('sms')
        ->and($result->status)->toBe(HealthStatus::Ok)
        ->and($result->message)->toBe('messaging.health.sms.fake');
});

it('fails with the fake driver in production', function () {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        $result = smsHealth();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }

    expect($result->status)->toBe(HealthStatus::Failed)
        ->and($result->message)->toBe('messaging.health.sms.not_configured')
        ->and($result->text())->toBe('Text messages are not set up. Members cannot sign in until you set them up in Settings → Messaging.');
});

it('fails when Termii has no API key or sender ID', function (?string $apiKey, ?string $senderId) {
    useTermii($apiKey, $senderId);

    expect(smsHealth()->status)->toBe(HealthStatus::Failed)
        ->and(smsHealth()->message)->toBe('messaging.health.sms.not_configured');
    Http::assertNothingSent();
})->with([[null, 'Union'], ['test-key', null]]);

it('fails when Termii refuses the key, and keeps the answer for 10 minutes', function () {
    useTermii();
    Http::fake(['*/api/get-balance*' => Http::response(['message' => 'Unauthorized'], 401)]);

    expect(smsHealth()->status)->toBe(HealthStatus::Failed)
        ->and(smsHealth()->message)->toBe('messaging.health.sms.rejected');
    Http::assertSentCount(1);

    $this->travel(11)->minutes();
    smsHealth();
    Http::assertSentCount(2);
});

it('warns while the test message was skipped', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.test_skipped', true);

    expect(smsHealth()->status)->toBe(HealthStatus::Warning)
        ->and(smsHealth()->message)->toBe('messaging.health.sms.unconfirmed');
});

it('warns when today\'s cap is reached', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 1);
    app(SmsSender::class)->send('+2348034127756', 'One');

    $result = smsHealth();
    expect($result->status)->toBe(HealthStatus::Warning)
        ->and($result->message)->toBe('messaging.health.sms.cap_reached')
        ->and($result->metrics['cap'])->toBe(1);
});

it('shows on the health page', function () {
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->shouldReceive('all')->andReturn([]);
    app()->instance(MasterSupervisorRepository::class, $repository);
    $this->asStaff(['core.health.view']);

    expect(app(HealthRunner::class)->run())->toHaveKey('sms');

    $this->get('/admin/health')->assertOk()
        ->assertSee(__('core.health.checks.sms'))
        ->assertSee(__('messaging.health.sms.fake'));
});
