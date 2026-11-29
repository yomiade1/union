<?php

declare(strict_types=1);

use Modules\Messaging\Sms\SmsMessage;
use Modules\Messaging\Sms\SmsRoute;

it('accepts an E.164 number', function () {
    $message = new SmsMessage('+2348034127756', 'Your code is 123456', SmsRoute::Transactional);

    expect($message->to)->toBe('+2348034127756')
        ->and($message->text)->toBe('Your code is 123456')
        ->and($message->route)->toBe(SmsRoute::Transactional);
});

it('rejects a local number', function () {
    new SmsMessage('08034127756', 'Hello');
})->throws(InvalidArgumentException::class);

it('rejects empty and over-480 text', function () {
    expect(fn () => new SmsMessage('+2348034127756', ''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new SmsMessage('+2348034127756', str_repeat('a', 481)))->toThrow(InvalidArgumentException::class)
        ->and((new SmsMessage('+2348034127756', str_repeat('a', 480)))->text)->toHaveLength(480);
});
