<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use Modules\Core\Health\HealthResult;
use Modules\Partners\Enums\CheckType;

/**
 * A provider of business identity checks (S4.14, ADR-040, INTEGRATIONS §6):
 * CAC, TIN, bank account and NIN lookups, picked by partners.checks.driver.
 * check() never throws for a provider answer or a network failure: it answers
 * found, not_found or unavailable with an error code.
 */
interface CheckDriver
{
    public function name(): string;

    public function supports(CheckType $type): bool;

    public function check(CheckType $type, CheckInput $input): CheckResult;

    /** @return array<array-key, string> bank code => bank name ("999" becomes an integer key: cast codes to string); [] when unavailable */
    public function banks(): array;

    public function health(): HealthResult;
}
