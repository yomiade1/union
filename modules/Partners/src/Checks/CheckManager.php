<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use Illuminate\Support\Manager;
use LogicException;
use Modules\Partners\Checks\Drivers\DojahDriver;

/**
 * Picks the identity-check driver named in partners.checks.driver (S4.14,
 * ADR-040). The fake driver is allowed in production, where it answers every
 * check as unavailable, so tasks fall back to an upload. `dojah` is the
 * first real driver (S4.15).
 */
final class CheckManager extends Manager
{
    public function getDefaultDriver(): string
    {
        $driver = setting('partners.checks.driver');

        return is_string($driver) && $driver !== '' ? $driver : 'fake';
    }

    /**
     * @param  string|null  $driver
     * @return CheckDriver
     */
    public function driver($driver = null)
    {
        $name = $driver ?? $this->getDefaultDriver();
        $instance = parent::driver($name);
        if (! $instance instanceof CheckDriver) {
            throw new LogicException("Check driver [{$name}] does not implement CheckDriver.");
        }

        return $instance;
    }

    protected function createFakeDriver(): CheckDriver
    {
        return $this->container->make(FakeCheckDriver::class);
    }

    protected function createDojahDriver(): CheckDriver
    {
        return $this->container->make(DojahDriver::class);
    }
}
