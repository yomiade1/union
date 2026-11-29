<?php

declare(strict_types=1);

use Modules\Messaging\Sms\SmsMessage;
use Modules\Messaging\Sms\SmsRoute;

it('records messages', function () {
    $fake = $this->fakeSms();
    $fake->assertNothingSent();

    $result = $fake->send(new SmsMessage('+2348034127756', 'Hello', SmsRoute::Transactional));

    expect($result->sent)->toBeTrue()
        ->and($result->providerRef)->not->toBeNull()
        ->and($fake->sent())->toHaveCount(1);
    $fake->assertSentCount(1);
});

it('checks a sent message with assertSentTo', function () {
    $fake = $this->fakeSms();
    $fake->send(new SmsMessage('+2348034127756', 'Your code is 123456'));

    $fake->assertSentTo('+2348034127756', fn (SmsMessage $message): bool => str_contains($message->text, '123456'));

    expect(fn () => $fake->assertSentTo('+2348034127756', fn (SmsMessage $message): bool => $message->text === 'other'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class);
    expect(fn () => $fake->assertSentTo('+2348099999999'))
        ->toThrow(PHPUnit\Framework\AssertionFailedError::class);
});

it('fails the next send once with failNext', function () {
    $fake = $this->fakeSms();
    $fake->failNext('timeout');

    $first = $fake->send(new SmsMessage('+2348034127756', 'One'));
    $second = $fake->send(new SmsMessage('+2348034127756', 'Two'));

    expect($first->sent)->toBeFalse()
        ->and($first->error)->toBe('timeout')
        ->and($second->sent)->toBeTrue();
    $fake->assertSentCount(1);
});
