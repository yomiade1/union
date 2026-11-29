<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Actions\UpdateSetting;
use Modules\Messaging\Sms\SmsCapReached;
use Modules\Messaging\Sms\SmsNotConfigured;
use Modules\Messaging\Sms\SmsRoute;
use Modules\Messaging\Sms\SmsSender;

it('uses the driver in messaging.sms.driver', function () {
    $fake = $this->fakeSms();
    app(SmsSender::class)->send('+2348034127756', 'Hello');
    $fake->assertSentCount(1);

    $update = app(UpdateSetting::class);
    $update->handle('system', 'messaging.sms.driver', 'termii');
    $update->handle('system', 'messaging.sms.sender_id', 'Union');
    $update->handle('system', 'messaging.sms.termii.api_key', 'test-key');
    Http::fake(['*' => Http::response(['message_id' => '42'])]);

    $result = app(SmsSender::class)->send('+2348034127756', 'Hello', SmsRoute::Marketing);

    expect($result->providerRef)->toBe('42');
    $fake->assertSentCount(1);
    Http::assertSentCount(1);
});

it('refuses the fake driver in production', function () {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        expect(fn () => app(SmsSender::class)->send('+2348034127756', 'Hello'))->toThrow(SmsNotConfigured::class)
            ->and(app(SmsSender::class)->available())->toBeFalse();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
    $this->fakeSms()->assertNothingSent();
});

it('throws SmsCapReached at the daily cap and is not available', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 2);
    $sender = app(SmsSender::class);

    $sender->send('+2348034127756', 'One');
    $sender->send('+2348034127756', 'Two');

    expect($sender->available())->toBeFalse()
        ->and(fn () => $sender->send('+2348034127756', 'Three'))->toThrow(SmsCapReached::class);
    $this->fakeSms()->assertSentCount(2);
    expect(Cache::get('messaging:sms:count:'.now('Africa/Lagos')->format('Y-m-d')))->toBe(2);
});

it('does not count failed sends', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 1);
    $sender = app(SmsSender::class);
    $this->fakeSms()->failNext();

    $failed = $sender->send('+2348034127756', 'One');

    expect($failed->sent)->toBeFalse()
        ->and($sender->available())->toBeTrue()
        ->and($sender->send('+2348034127756', 'Two')->sent)->toBeTrue();
});

it('logs the masked number and never the text', function () {
    Log::spy();
    $this->fakeSms()->failNext('timeout');

    app(SmsSender::class)->send('+2348034127756', 'Your code is 654321');
    app(SmsSender::class)->send('+2348034127756', 'Your code is 654321');

    $check = function (string $message, array $context): bool {
        $flat = json_encode($context, JSON_THROW_ON_ERROR);

        return $context['to'] === '+234803****756'
            && $context['driver'] === 'fake'
            && $context['route'] === 'transactional'
            && ! str_contains($flat, '654321')
            && ! str_contains($flat, '8034127756');
    };
    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'sms.sent' && $check($message, $context));
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === 'sms.failed' && $context['error'] === 'timeout' && $check($message, $context));
});
