<?php

declare(strict_types=1);

namespace Modules\Partners\Checks\Drivers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Core\Health\HealthResult;
use Modules\Partners\Checks\CheckDriver;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;
use Throwable;

/**
 * Dojah's lookup API (S4.15, ADR-040, INTEGRATIONS §6), checked against
 * docs.dojah.io on 2026-12-01. Every request sends the AppId header and the
 * secret key as-is in Authorization, waits partners.checks.timeout_seconds,
 * and is tried once more after a connection failure, a 5xx or a 424 (lookups
 * are safe to repeat). Settings: partners.checks.dojah.environment (live or
 * sandbox, mapped to Dojah's own hosts in BASE_URLS, never a free address),
 * .app_id and .secret_key. Response bodies, numbers and names are never stored here or
 * logged; check() never throws.
 */
final class DojahDriver implements CheckDriver
{
    public const string BANKS_CACHE_KEY = 'partners:checks:dojah:banks';

    /** The only hosts the secret key and the numbers are sent to (M4 close review). */
    public const array BASE_URLS = ['live' => 'https://api.dojah.io', 'sandbox' => 'https://sandbox.dojah.io'];

    public const int BANKS_CACHE_SECONDS = 86400;

    /** Dojah's company_type for each CAC registration kind. */
    public const array COMPANY_TYPES = [
        'rc' => 'COMPANY',
        'bn' => 'BUSINESS_NAME',
        'it' => 'INCORPORATED_TRUSTEES',
    ];

    /** Affiliate types kept as directors (shareholders and secretaries are not). */
    private const array DIRECTOR_ROLES = ['DIRECTOR', 'PROPRIETOR', 'TRUSTEE'];

    public function name(): string
    {
        return 'dojah';
    }

    public function supports(CheckType $type): bool
    {
        return true;
    }

    public function check(CheckType $type, CheckInput $input): CheckResult
    {
        if (! $this->configured()) {
            return CheckResult::unavailable('not_configured');
        }

        [$path, $query] = match ($type) {
            CheckType::Cac => ['/api/v1/kyc/cac/advance', self::cacQuery($input)],
            CheckType::Tin => ['/api/v1/kyc/tin', ['tin' => $input->number]],
            CheckType::BankAccount => ['/api/v1/general/account', ['account_number' => $input->number, 'bank_code' => (string) $input->bankCode]],
            CheckType::Nin => ['/api/v1/kyc/nin', ['nin' => $input->number]],
        };

        try {
            $response = $this->http()->get($path, $query);
        } catch (ConnectionException) {
            return CheckResult::unavailable('timeout');
        } catch (HttpClientException) {
            return CheckResult::unavailable('bad_response');
        }

        return $this->answer($type, $response);
    }

    /**
     * @return array<array-key, string>
     */
    public function banks(): array
    {
        if (! $this->configured()) {
            return [];
        }

        $cached = Cache::get(self::BANKS_CACHE_KEY);
        if (is_array($cached) && $cached !== []) {
            /** @var array<array-key, string> $cached */
            return $cached;
        }

        try {
            $response = $this->http()->get('/api/v1/general/banks');
        } catch (HttpClientException) {
            return [];
        }

        $entity = $response->status() === 200 ? $response->json('entity') : null;
        if (! is_array($entity) || ! array_is_list($entity)) {
            return [];
        }

        $banks = [];
        foreach ($entity as $bank) {
            $code = is_array($bank) ? ($bank['code'] ?? null) : null;
            $name = is_array($bank) ? ($bank['name'] ?? null) : null;
            if ((is_string($code) || is_int($code)) && (string) $code !== '' && is_string($name) && trim($name) !== '') {
                $banks[(string) $code] = trim($name);
            }
        }

        if ($banks !== []) {
            Cache::put(self::BANKS_CACHE_KEY, $banks, self::BANKS_CACHE_SECONDS);
        }

        return $banks;
    }

    public function health(): HealthResult
    {
        if (! $this->configured()) {
            return HealthResult::failed('partners.health.checks.not_configured');
        }

        try {
            $response = $this->http()->get('/api/v1/balance');
        } catch (HttpClientException) {
            return HealthResult::failed('partners.health.checks.unreachable');
        }

        if (in_array($response->status(), [401, 403], true)) {
            return HealthResult::failed('partners.health.checks.rejected');
        }

        $balance = $response->status() === 200 ? $response->json('entity.wallet_balance') : null;
        if (! is_numeric($balance)) {
            return HealthResult::failed('partners.health.checks.unreachable');
        }

        return HealthResult::ok('partners.health.checks.ok');
    }

    private function answer(CheckType $type, Response $response): CheckResult
    {
        $status = $response->status();

        if ($status === 404 || ($status === 400 && self::saysNotFound($response))) {
            return CheckResult::notFound(self::reference($response));
        }
        if ($response->serverError()) {
            return CheckResult::unavailable('http_5xx');
        }
        if ($status !== 200) {
            return CheckResult::unavailable('http_'.$status);
        }

        $entity = $response->json('entity');
        if (! is_array($entity) || $entity === [] || array_is_list($entity)) {
            return CheckResult::unavailable('bad_response');
        }

        $data = match ($type) {
            CheckType::Cac => self::cacData($entity),
            CheckType::Tin => self::named('tax_name', $entity, ['taxpayer_name', 'company_name']),
            CheckType::BankAccount => self::named('account_name', $entity, ['account_name']),
            CheckType::Nin => self::ninData($entity),
        };

        if ($data === null) {
            return CheckResult::unavailable('bad_response');
        }

        return CheckResult::found($data, self::reference($response));
    }

    /**
     * @return array{rc_number: string, company_type: string}
     */
    private static function cacQuery(CheckInput $input): array
    {
        $number = strtoupper($input->number);
        $type = $input->cacType;
        if ($type === null) {
            $type = CacType::tryFrom(strtolower(substr($number, 0, 2))) ?? CacType::Rc;
        }

        return [
            'rc_number' => (string) preg_replace('/^(RC|BN|IT)/', '', $number),
            'company_type' => self::COMPANY_TYPES[$type->value],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $entity
     * @return array<string, mixed>|null
     */
    private static function cacData(array $entity): ?array
    {
        $legalName = self::text($entity['company_name'] ?? null);
        if ($legalName === null) {
            return null;
        }

        $address = [];
        foreach (['address', 'city', 'state'] as $key) {
            $part = self::text($entity[$key] ?? null);
            if ($part !== null && ! in_array(mb_strtolower($part), array_map('mb_strtolower', $address), true)) {
                $address[] = $part;
            }
        }

        $directors = [];
        $affiliates = $entity['affiliates'] ?? [];
        foreach (is_array($affiliates) ? $affiliates : [] as $affiliate) {
            if (! is_array($affiliate)) {
                continue;
            }
            $role = strtoupper((string) self::text($affiliate['affiliate_type'] ?? $affiliate['position'] ?? null));
            $kept = null;
            foreach (self::DIRECTOR_ROLES as $director) {
                if (str_contains($role, $director)) {
                    $kept = strtolower($director);
                    break;
                }
            }
            $name = self::text($affiliate['name'] ?? null)
                ?? self::joined([$affiliate['first_name'] ?? null, $affiliate['middle_name'] ?? null, $affiliate['last_name'] ?? null]);
            if ($kept !== null && $name !== null) {
                $directors[] = ['name' => $name, 'role' => $kept];
            }
        }

        return [
            'legal_name' => $legalName,
            'registered_on' => self::date($entity['date_of_registration'] ?? $entity['registration_date'] ?? null),
            'address' => $address === [] ? null : implode(', ', $address),
            'company_status' => self::text($entity['status'] ?? $entity['company_status'] ?? null),
            'directors' => $directors,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $entity
     * @return array{full_name: string}|null
     */
    private static function ninData(array $entity): ?array
    {
        $name = self::joined([$entity['first_name'] ?? null, $entity['middle_name'] ?? null, $entity['last_name'] ?? null]);

        return $name === null ? null : ['full_name' => $name];
    }

    /**
     * @param  array<array-key, mixed>  $entity
     * @param  list<string>  $fields  tried in order
     * @return array<string, string>|null
     */
    private static function named(string $key, array $entity, array $fields): ?array
    {
        foreach ($fields as $field) {
            $value = self::text($entity[$field] ?? null);
            if ($value !== null) {
                return [$key => $value];
            }
        }

        return null;
    }

    private static function saysNotFound(Response $response): bool
    {
        $error = $response->json('error') ?? $response->json('message');

        return is_string($error) && str_contains(strtolower($error), 'not found');
    }

    private static function reference(Response $response): ?string
    {
        foreach (['entity.reference', 'reference', 'entity.reference_id', 'reference_id', 'request_id'] as $path) {
            $value = $response->json($path);
            if ((is_string($value) || is_int($value)) && (string) $value !== '') {
                return mb_substr((string) $value, 0, 100);
            }
        }

        return null;
    }

    private static function date(mixed $value): ?string
    {
        $value = self::text($value);
        if ($value === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<mixed>  $parts
     */
    private static function joined(array $parts): ?string
    {
        $words = array_values(array_filter(array_map(self::text(...), $parts), fn (?string $part): bool => $part !== null));

        return $words === [] ? null : implode(' ', $words);
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    private function http(): PendingRequest
    {
        $timeout = setting('partners.checks.timeout_seconds');
        $timeout = is_int($timeout) ? $timeout : 5;

        return Http::baseUrl(self::BASE_URLS[$this->setting('partners.checks.dojah.environment') ?? 'live'] ?? self::BASE_URLS['live'])
            ->timeout($timeout)
            ->connectTimeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'AppId' => (string) $this->setting('partners.checks.dojah.app_id'),
                'Authorization' => (string) $this->setting('partners.checks.dojah.secret_key'),
            ])
            ->retry(2, 200, fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 424)), throw: false);
    }

    private function configured(): bool
    {
        return $this->setting('partners.checks.dojah.app_id') !== null
            && $this->setting('partners.checks.dojah.secret_key') !== null;
    }

    private function setting(string $key): ?string
    {
        $value = setting($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
