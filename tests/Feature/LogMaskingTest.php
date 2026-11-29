<?php

declare(strict_types=1);

use App\Support\Logging\MaskingTap;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

test('log channels mask personal data and secrets', function () {
    // A configured channel, so the tap comes from config/logging.php.
    $handler = new TestHandler;
    $logger = Log::channel('null')->getLogger();
    assert($logger instanceof Logger);
    $logger->pushHandler($handler);

    Log::channel('null')->info('Code sent to ada@example.com on 08034127756', [
        'password' => 'x',
        'phone' => '08034127756',
        'nested' => ['otp' => '123456', 'note' => 'call +2348034127756'],
    ]);

    $record = $handler->getRecords()[0];

    expect($record->message)->toBe('Code sent to a**@example.com on 0803****756')
        ->and($record->context['password'])->toBe('••••')
        ->and($record->context['phone'])->toBe('0803****756')
        ->and($record->context['nested']['otp'])->toBe('••••')
        ->and($record->context['nested']['note'])->toBe('call +234803****756');
});

test('every configured channel has the masking tap', function () {
    foreach (config('logging.channels') as $channel) {
        expect($channel['tap'] ?? [])->toContain(MaskingTap::class);
    }
});
