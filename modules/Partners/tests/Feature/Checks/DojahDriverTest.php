<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Health\HealthStatus;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\Drivers\DojahDriver;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;

function dojahFixture(string $name): array
{
    $data = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/dojah/'.$name.'.json'), true);

    return is_array($data) ? $data : [];
}

function dojahSent(): ClientRequest
{
    $recorded = Http::recorded();
    expect($recorded)->not->toBeEmpty();

    return $recorded[count($recorded) - 1][0];
}

beforeEach(function () {
    Sleep::fake();
    $update = app(UpdateSetting::class);
    $update->handle('system', 'partners.checks.dojah.app_id', 'app-test-1');
    $update->handle('system', 'partners.checks.dojah.secret_key', 'sk-test-1');
    $update->handle('system', 'partners.checks.driver', 'dojah');
    $this->driver = app(CheckManager::class)->driver();
});

it('is the driver named dojah in the manager and supports every check type', function () {
    expect($this->driver)->toBeInstanceOf(DojahDriver::class)
        ->and($this->driver->name())->toBe('dojah');
    foreach (CheckType::cases() as $type) {
        expect($this->driver->supports($type))->toBeTrue();
    }
});

it('maps a CAC answer to the normalised data and sends the documented request', function () {
    Http::fake(['api.dojah.io/api/v1/kyc/cac/advance*' => Http::response(dojahFixture('cac'))]);

    $result = $this->driver->check(CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc));

    expect($result->status)->toBe(CheckStatus::Found)
        ->and($result->data)->toBe([
            'legal_name' => 'ADEBAYO STORES LIMITED',
            'registered_on' => '2019-03-14',
            'address' => '12 Allen Avenue, Ikeja, Lagos',
            'company_status' => 'ACTIVE',
            'directors' => [['name' => 'BOLA ADEBAYO', 'role' => 'director']],
        ])
        ->and($result->error)->toBeNull();

    $request = dojahSent();
    expect($request->method())->toBe('GET')
        ->and($request->url())->toBe('https://api.dojah.io/api/v1/kyc/cac/advance?rc_number=1234567&company_type=COMPANY')
        ->and($request->header('AppId'))->toBe(['app-test-1'])
        ->and($request->header('Authorization'))->toBe(['sk-test-1'])
        ->and($request->header('Accept'))->toBe(['application/json']);
});

it('sends the company type for RC, BN and IT numbers and strips the prefix', function (CacType $type, string $number, string $query) {
    Http::fake(['*' => Http::response(dojahFixture('cac'))]);

    $this->driver->check(CheckType::Cac, new CheckInput($number, cacType: $type));

    expect(dojahSent()->url())->toBe('https://api.dojah.io/api/v1/kyc/cac/advance?'.$query);
})->with([
    'company' => [CacType::Rc, 'RC1234567', 'rc_number=1234567&company_type=COMPANY'],
    'business name' => [CacType::Bn, 'BN2345678', 'rc_number=2345678&company_type=BUSINESS_NAME'],
    'trustees' => [CacType::It, 'IT34567', 'rc_number=34567&company_type=INCORPORATED_TRUSTEES'],
]);

it('maps a tax number answer', function () {
    Http::fake(['api.dojah.io/api/v1/kyc/tin*' => Http::response(dojahFixture('tin'))]);

    $result = $this->driver->check(CheckType::Tin, new CheckInput('123456780001', name: 'Adebayo Stores'));

    expect($result->status)->toBe(CheckStatus::Found)
        ->and($result->data)->toBe(['tax_name' => 'ADEBAYO STORES LIMITED'])
        ->and($result->providerRef)->toBe('dj-tin-0001')
        ->and(dojahSent()->url())->toBe('https://api.dojah.io/api/v1/kyc/tin?tin=123456780001');
});

it('maps a bank account answer', function () {
    Http::fake(['api.dojah.io/api/v1/general/account*' => Http::response(dojahFixture('account'))]);

    $result = $this->driver->check(CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'));

    expect($result->status)->toBe(CheckStatus::Found)
        ->and($result->data)->toBe(['account_name' => 'ADEBAYO STORES LIMITED'])
        ->and(dojahSent()->url())->toBe('https://api.dojah.io/api/v1/general/account?account_number=0123456789&bank_code=058');
});

it('maps a NIN answer to the full name only', function () {
    Http::fake(['api.dojah.io/api/v1/kyc/nin*' => Http::response(dojahFixture('nin'))]);

    $result = $this->driver->check(CheckType::Nin, new CheckInput('70123456789'));

    expect($result->status)->toBe(CheckStatus::Found)
        ->and($result->data)->toBe(['full_name' => 'BOLA ADE ADEBAYO'])
        ->and(dojahSent()->url())->toBe('https://api.dojah.io/api/v1/kyc/nin?nin=70123456789');
});

it('answers not found for a 404 and for a 400 that says not found', function (int $status, array $body) {
    Http::fake(['*' => Http::response($body, $status)]);

    $result = $this->driver->check(CheckType::Cac, new CheckInput('RC1234000', cacType: CacType::Rc));

    expect($result->status)->toBe(CheckStatus::NotFound)
        ->and($result->data)->toBe([]);
})->with([
    '404' => [404, dojahFixture('cac_not_found')],
    '400 not found' => [400, ['error' => 'Record Not Found']],
]);

it('answers unavailable without retrying for refused credentials and other client errors', function (int $status, string $error) {
    Http::fake(['*' => Http::response(['error' => 'No'], $status)]);

    $result = $this->driver->check(CheckType::Tin, new CheckInput('123456780001'));

    expect($result->status)->toBe(CheckStatus::Unavailable)
        ->and($result->error)->toBe($error);
    Http::assertSentCount(1);
})->with([
    '401' => [401, 'http_401'],
    '403' => [403, 'http_403'],
    '402 wallet empty' => [402, 'http_402'],
    '400 other' => [400, 'http_400'],
]);

it('retries a server error once, then answers unavailable', function () {
    Http::fakeSequence()->push(['error' => 'down'], 500)->push(['error' => 'down'], 503);

    $result = $this->driver->check(CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'));

    expect($result->status)->toBe(CheckStatus::Unavailable)
        ->and($result->error)->toBe('http_5xx');
    Http::assertSentCount(2);
});

it('uses the second answer when the retry works', function () {
    Http::fakeSequence()->push(['error' => 'down'], 502)->push(dojahFixture('account'));

    $result = $this->driver->check(CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'));

    expect($result->status)->toBe(CheckStatus::Found);
    Http::assertSentCount(2);
});

it('retries a source that is down (424) once, then answers unavailable', function () {
    Http::fake(['*' => Http::response(['error' => 'Service unavailable'], 424)]);

    $result = $this->driver->check(CheckType::Nin, new CheckInput('70123456789'));

    expect($result->status)->toBe(CheckStatus::Unavailable)
        ->and($result->error)->toBe('http_424');
    Http::assertSentCount(2);
});

it('answers unavailable with timeout when the connection fails', function () {
    Http::fake(['*' => Http::failedConnection()]);

    $result = $this->driver->check(CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc));

    expect($result->status)->toBe(CheckStatus::Unavailable)
        ->and($result->error)->toBe('timeout');
});

it('honours the timeout setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.timeout_seconds', 7);
    Http::fake(['*' => Http::response(dojahFixture('account'))]);

    $driver = new DojahDriver;
    $options = (fn () => $this->http()->getOptions())->call($driver);

    expect($options['timeout'])->toBe(7)
        ->and($options['connect_timeout'])->toBe(7);
});

it('answers bad_response when the expected fields are missing', function (CheckType $type, array $body) {
    Http::fake(['*' => Http::response($body)]);

    $result = $this->driver->check($type, new CheckInput('RC1234567', cacType: CacType::Rc, bankCode: '058'));

    expect($result->status)->toBe(CheckStatus::Unavailable)
        ->and($result->error)->toBe('bad_response');
})->with([
    'cac without a name' => [CheckType::Cac, ['entity' => ['rc_number' => '1234567']]],
    'tin without a name' => [CheckType::Tin, ['entity' => ['tin' => '1']]],
    'account without a name' => [CheckType::BankAccount, ['entity' => ['account_number' => '0123456789']]],
    'nin without names' => [CheckType::Nin, ['entity' => ['nin' => '70123456789']]],
    'no entity' => [CheckType::Tin, ['message' => 'ok']],
    'entity is a list' => [CheckType::Cac, ['entity' => [['company_name' => 'X']]]],
]);

it('sends no request without an app id or a secret key', function (string $missing) {
    app(UpdateSetting::class)->handle('system', 'partners.checks.dojah.'.$missing, null);
    Http::fake();

    $driver = new DojahDriver;
    foreach (CheckType::cases() as $type) {
        $result = $driver->check($type, new CheckInput('RC1234567', cacType: CacType::Rc, bankCode: '058'));
        expect($result->status)->toBe(CheckStatus::Unavailable)
            ->and($result->error)->toBe('not_configured');
    }

    expect($driver->banks())->toBe([])
        ->and($driver->health()->status)->toBe(HealthStatus::Failed)
        ->and($driver->health()->message)->toBe('partners.health.checks.not_configured');
    Http::assertNothingSent();
})->with(['app_id', 'secret_key']);

it('uses the sandbox address when the environment setting says sandbox', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.dojah.environment', 'sandbox');
    Http::fake(['sandbox.dojah.io/*' => Http::response(dojahFixture('account'))]);

    (new DojahDriver)->check(CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'));

    expect(dojahSent()->url())->toStartWith('https://sandbox.dojah.io/api/v1/general/account?');
});

it('lists banks and keeps the list for a day', function () {
    Cache::forget(DojahDriver::BANKS_CACHE_KEY);
    Http::fake(['api.dojah.io/api/v1/general/banks' => Http::response(dojahFixture('banks'))]);

    $banks = $this->driver->banks();
    expect($banks)->toBe(['044' => 'Access Bank', '011' => 'First Bank of Nigeria', '058' => 'Guaranty Trust Bank', 50211 => 'Kuda Microfinance Bank'])
        ->and($this->driver->banks())->toBe($banks);
    Http::assertSentCount(1);

    $this->travel(23)->hours();
    $this->driver->banks();
    Http::assertSentCount(1);

    $this->travel(2)->hours();
    $this->driver->banks();
    Http::assertSentCount(2);
});

it('does not keep an empty or failed bank list', function () {
    Cache::forget(DojahDriver::BANKS_CACHE_KEY);
    Http::fakeSequence()->push(['error' => 'down'], 401)->push(dojahFixture('banks'));

    expect($this->driver->banks())->toBe([])
        ->and($this->driver->banks())->toHaveCount(4);
});

it('reports health from the wallet balance', function () {
    Http::fake(['api.dojah.io/api/v1/balance' => Http::response(dojahFixture('balance'))]);

    $health = $this->driver->health();

    expect($health->status)->toBe(HealthStatus::Ok)
        ->and($health->message)->toBe('partners.health.checks.ok')
        ->and(dojahSent()->url())->toBe('https://api.dojah.io/api/v1/balance');
});

it('reports failing health', function (Closure $response, string $message) {
    Http::fake(['*' => $response()]);

    $health = $this->driver->health();

    expect($health->status)->toBe(HealthStatus::Failed)
        ->and($health->message)->toBe($message);
})->with([
    'refused' => [fn () => Http::response(['error' => 'No'], 401), 'partners.health.checks.rejected'],
    'server error' => [fn () => Http::response([], 500), 'partners.health.checks.unreachable'],
    'no connection' => [fn () => Http::failedConnection(), 'partners.health.checks.unreachable'],
    'no balance' => [fn () => Http::response(['entity' => ['wallet_balance' => 'n/a']]), 'partners.health.checks.unreachable'],
]);

it('writes no number, name or key to the logs', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });
    Http::fake([
        'api.dojah.io/api/v1/kyc/cac/*' => Http::response(dojahFixture('cac')),
        'api.dojah.io/api/v1/kyc/tin*' => Http::response(['error' => 'down'], 500),
        'api.dojah.io/api/v1/general/account*' => Http::failedConnection(),
        'api.dojah.io/api/v1/kyc/nin*' => Http::response(['entity' => []]),
    ]);

    $this->driver->check(CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc));
    $this->driver->check(CheckType::Tin, new CheckInput('123456780001', name: 'Adebayo Stores'));
    $this->driver->check(CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058', name: 'Adebayo Stores'));
    $this->driver->check(CheckType::Nin, new CheckInput('70123456789'));

    $leaks = ['1234567', '123456780001', '0123456789', '70123456789', 'ADEBAYO', 'Adebayo', 'sk-test-1', 'app-test-1'];
    foreach ($logged as $line) {
        foreach ($leaks as $leak) {
            expect($line)->not->toContain($leak);
        }
    }
    Log::info('partners.check', ['driver' => 'dojah']);
    expect($logged)->not->toBeEmpty();
});

it('keeps stray requests refused', function () {
    expect(fn () => Http::get('https://api.dojah.io/api/v1/balance'))->toThrow(RuntimeException::class);
});

it('only ever sends to Dojah\'s own two addresses', function () {
    expect(DojahDriver::BASE_URLS)->toBe(['live' => 'https://api.dojah.io', 'sandbox' => 'https://sandbox.dojah.io'])
        ->and(fn () => app(UpdateSetting::class)->handle('system', 'partners.checks.dojah.environment', 'https://attacker.example'))
        ->toThrow(App\Support\Settings\InvalidSettingValue::class)
        ->and(app(App\Support\Settings\SettingsRegistry::class)->has('partners.checks.dojah.base_url'))->toBeFalse();
});
