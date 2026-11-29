<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Queue;
use Modules\Messaging\Jobs\SendSms;
use Modules\Messaging\Sms\SmsRoute;
use Modules\Messaging\Sms\SmsSender;
use Modules\Messaging\Sms\SmsSendFailed;

it('is a queued, encrypted job', function () {
    $job = new SendSms('+2348034127756', 'Your code is 123456', SmsRoute::Transactional);

    expect($job)->toBeInstanceOf(ShouldQueue::class)
        ->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([5, 30]);

    Queue::fake();
    SendSms::dispatch('+2348034127756', 'Your code is 123456')->onQueue('critical');
    Queue::assertPushedOn('critical', SendSms::class);
});

it('is retried on timeout and http_5xx, not on http_400', function () {
    $fake = $this->fakeSms();
    $job = new SendSms('+2348034127756', 'Hello', SmsRoute::Transactional);

    $fake->failNext('timeout');
    expect(fn () => $job->handle(app(SmsSender::class)))->toThrow(SmsSendFailed::class, 'timeout');

    $fake->failNext('http_5xx');
    expect(fn () => $job->handle(app(SmsSender::class)))->toThrow(SmsSendFailed::class, 'http_5xx');

    $fake->failNext('http_400');
    $job->handle(app(SmsSender::class));

    $fake->assertSentCount(0);
    $job->handle(app(SmsSender::class));
    $fake->assertSentCount(1);
});
