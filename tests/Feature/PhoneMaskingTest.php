<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

it('writes masked values for a log message holding both number forms', function () {
    $handler = new TestHandler;
    $logger = Log::channel('null')->getLogger();
    assert($logger instanceof Logger);
    $logger->pushHandler($handler);

    Log::channel('null')->info('Code for +2348034127756 and 0803 412 7756', ['note' => 'call +234 803 412 7756']);

    $record = $handler->getRecords()[0];

    expect($record->message)->toBe('Code for +234803****756 and 0803****756')
        ->and($record->context['note'])->toBe('call +234803****756')
        ->and($record->message.$record->context['note'])->not->toContain('412');
});
