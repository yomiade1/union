<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Health\HealthStatus;
use Modules\Messaging\Sms\Drivers\TermiiSmsDriver;
use Modules\Messaging\Sms\SmsMessage;
use Modules\Messaging\Sms\SmsRoute;

beforeEach(function () {
    $update = app(UpdateSetting::class);
    $update->handle('system', 'messaging.sms.sender_id', 'Union');
    $update->handle('system', 'messaging.sms.termii.api_key', 'test-key');
    $update->handle('system', 'messaging.sms.termii.secret_key', 'test-secret');
    $this->driver = app(TermiiSmsDriver::class);
});

it('posts the documented JSON with channel dnd for transactional and generic for marketing', function () {
    Http::fake(['api.ng.termii.com/api/sms/send' => Http::response(['code' => 'ok', 'message_id' => '9122821270554876574', 'message' => 'Successfully Sent'])]);

    $this->driver->send(new SmsMessage('+2348034127756', 'Your code is 123456', SmsRoute::Transactional));
    $this->driver->send(new SmsMessage('+2348034127756', 'A new deal', SmsRoute::Marketing));

    $requests = Http::recorded();
    expect($requests)->toHaveCount(2);

    /** @var ClientRequest $first */
    $first = $requests[0][0];
    expect($first->method())->toBe('POST')
        ->and($first->url())->toBe('https://api.ng.termii.com/api/sms/send')
        ->and($first->isJson())->toBeTrue()
        ->and($first->data())->toBe([
            'api_key' => 'test-key',
            'to' => '2348034127756',
            'from' => 'Union',
            'sms' => 'Your code is 123456',
            'type' => 'plain',
            'channel' => 'dnd',
        ])
        ->and($requests[1][0]->data()['channel'])->toBe('generic');
});

it('returns the message_id', function () {
    Http::fake(['*' => Http::response(['code' => 'ok', 'message_id' => '9122821270554876574'])]);

    $result = $this->driver->send(new SmsMessage('+2348034127756', 'Hello'));

    expect($result->sent)->toBeTrue()
        ->and($result->providerRef)->toBe('9122821270554876574')
        ->and($result->error)->toBeNull();
});

it('sends no request when not configured', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.termii.api_key', null);
    Http::fake();

    $result = app(TermiiSmsDriver::class)->send(new SmsMessage('+2348034127756', 'Hello'));

    expect($result->sent)->toBeFalse()->and($result->error)->toBe('not_configured');
    Http::assertNothingSent();
});

it('maps a timeout, a 5xx and a 400 to the error codes', function (mixed $response, string $error) {
    Http::fake(['*' => $response]);

    $result = $this->driver->send(new SmsMessage('+2348034127756', 'Hello'));

    expect($result->sent)->toBeFalse()->and($result->error)->toBe($error);
})->with([
    'timeout' => [fn () => Http::failedConnection(), 'timeout'],
    '5xx' => [fn () => Http::response('down', 503), 'http_5xx'],
    '400' => [fn () => Http::response(['message' => 'bad'], 400), 'http_400'],
    '200 without message_id' => [fn () => Http::response(['code' => 'error']), 'no_message_id'],
]);

it('reports health ok with the balance, and rejected on 401', function () {
    Http::fake(['api.ng.termii.com/api/get-balance*' => Http::sequence()
        ->push(['user' => 'x', 'balance' => 785.57, 'currency' => 'NGN'])
        ->push(['message' => 'Unauthorized'], 401)
        ->push('down', 500)]);

    $ok = $this->driver->health();
    $rejected = $this->driver->health();
    $down = $this->driver->health();

    expect($ok->status)->toBe(HealthStatus::Ok)
        ->and($ok->metrics['balance'])->toBe(785.57)
        ->and($rejected->status)->toBe(HealthStatus::Failed)
        ->and($rejected->message)->toBe('messaging.health.sms.rejected')
        ->and($down->message)->toBe('messaging.health.sms.unreachable');
    Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'GET' && $request['api_key'] === 'test-key');
});

it('reports not configured health without a request', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.sender_id', null);
    Http::fake();

    expect(app(TermiiSmsDriver::class)->health()->message)->toBe('messaging.health.sms.not_configured');
    Http::assertNothingSent();
});

it('parses a delivery report with a good signature and refuses a bad one', function () {
    $body = json_encode(['type' => 'outbound', 'message_id' => 'abc-123', 'status' => 'DELIVERED', 'receiver' => '2348034127756'], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha512', $body, 'test-secret');

    $good = Request::create('/hook', 'POST', server: ['HTTP_X_TERMII_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $body);
    $bad = Request::create('/hook', 'POST', server: ['HTTP_X_TERMII_SIGNATURE' => 'nope', 'CONTENT_TYPE' => 'application/json'], content: $body);

    $report = $this->driver->parseDeliveryReport($good);

    expect($report)->not->toBeNull()
        ->and($report?->providerRef)->toBe('abc-123')
        ->and($report?->status)->toBe('delivered')
        ->and($this->driver->parseDeliveryReport($bad))->toBeNull();
});

it('maps delivery report statuses', function (string $status, string $expected) {
    $body = json_encode(['message_id' => 'x', 'status' => $status], JSON_THROW_ON_ERROR);
    $request = Request::create('/hook', 'POST', server: ['HTTP_X_TERMII_SIGNATURE' => hash_hmac('sha512', $body, 'test-secret')], content: $body);

    expect($this->driver->parseDeliveryReport($request)?->status)->toBe($expected);
})->with([
    ['Delivered', 'delivered'],
    ['Message Failed', 'failed'],
    ['Rejected', 'failed'],
    ['Expired', 'failed'],
    ['DND Active on Phone Number', 'failed'],
    ['Message Sent', 'unknown'],
]);

it('lets no request leave the test', function () {
    expect(fn () => Http::get('https://api.ng.termii.com/api/get-balance'))->toThrow(RuntimeException::class);
});
