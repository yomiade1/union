<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use Carbon\CarbonImmutable;
use Modules\Core\Health\HealthResult;
use Modules\Partners\Enums\CheckType;

/**
 * The identity-check driver for tests and local work (S4.14, ADR-040). In
 * production it answers every check as unavailable (`not_configured`) and
 * lists no banks, so a production install with no provider falls back to
 * uploads. Elsewhere it records each call and answers: what respond() set for
 * the type and number; numbers ending 000 not found; ending 999 unavailable
 * (`timeout`); anything else found, with names made from the input name.
 */
final class FakeCheckDriver implements CheckDriver
{
    /** @var array<array-key, string> */
    public const array BANKS = [
        '044' => 'Access Bank',
        '058' => 'GTBank',
        '011' => 'First Bank',
        '033' => 'UBA',
        '057' => 'Zenith Bank',
        '999' => 'Test Bank',
    ];

    /** Times health() was asked. */
    public int $healthCalls = 0;

    /** @var list<array{type: CheckType, input: CheckInput}> */
    private array $calls = [];

    /** @var array<string, CheckResult> "type:number" => answer */
    private array $responses = [];

    public function name(): string
    {
        return 'fake';
    }

    public function supports(CheckType $type): bool
    {
        return true;
    }

    public function check(CheckType $type, CheckInput $input): CheckResult
    {
        if (self::inProduction()) {
            return CheckResult::unavailable('not_configured');
        }

        $this->calls[] = ['type' => $type, 'input' => $input];
        $set = $this->responses[$type->value.':'.$input->number] ?? null;
        if ($set instanceof CheckResult) {
            return $set;
        }
        if (str_ends_with($input->number, '000')) {
            return CheckResult::notFound('fake-'.$type->value);
        }
        if (str_ends_with($input->number, '999')) {
            return CheckResult::unavailable('timeout');
        }

        $name = $input->name !== null && trim($input->name) !== '' ? mb_strtoupper(trim($input->name)) : null;

        return CheckResult::found(match ($type) {
            CheckType::Cac => [
                'legal_name' => ($name ?? 'TEST BUSINESS').' LIMITED',
                'registered_on' => CarbonImmutable::today()->subYears(2)->toDateString(),
                'address' => '12 Allen Avenue, Ikeja, Lagos',
                'company_status' => 'ACTIVE',
                'directors' => [['name' => 'Test Director', 'role' => 'director']],
            ],
            CheckType::Tin => ['tax_name' => $name ?? 'TEST BUSINESS'],
            CheckType::BankAccount => ['account_name' => $name ?? 'TEST BUSINESS'],
            CheckType::Nin => ['full_name' => $name ?? 'TEST PERSON'],
        }, 'fake-'.$type->value);
    }

    /**
     * @return array<array-key, string>
     */
    public function banks(): array
    {
        return self::inProduction() ? [] : self::BANKS;
    }

    public function health(): HealthResult
    {
        $this->healthCalls++;

        return HealthResult::ok('partners.health.checks.fake');
    }

    /**
     * Sets the answer for a type and number (tests).
     */
    public function respond(CheckType $type, string $number, CheckResult $result): void
    {
        $this->responses[$type->value.':'.$number] = $result;
    }

    /**
     * @return list<array{type: CheckType, input: CheckInput}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    private static function inProduction(): bool
    {
        return app()->isProduction();
    }
}
