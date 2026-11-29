<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use Illuminate\Support\Manager;
use LogicException;
use Modules\Messaging\Sms\Drivers\FakeSmsDriver;
use Modules\Messaging\Sms\Drivers\TermiiSmsDriver;

/**
 * Picks the SMS driver named in the messaging.sms.driver setting (ADR-025).
 * The fake driver is refused in production.
 */
final class SmsManager extends Manager
{
    public function getDefaultDriver(): string
    {
        $driver = setting('messaging.sms.driver');

        return is_string($driver) && $driver !== '' ? $driver : 'fake';
    }

    /**
     * @param  string|null  $driver
     * @return SmsDriver
     *
     * @throws SmsNotConfigured when the fake driver is chosen in production
     */
    public function driver($driver = null)
    {
        $name = $driver ?? $this->getDefaultDriver();
        if ($name === 'fake' && $this->container->make('app')->isProduction()) {
            throw SmsNotConfigured::fakeInProduction();
        }

        $instance = parent::driver($name);
        if (! $instance instanceof SmsDriver) {
            throw new LogicException("SMS driver [{$name}] does not implement SmsDriver.");
        }

        return $instance;
    }

    protected function createFakeDriver(): SmsDriver
    {
        return $this->container->make(FakeSmsDriver::class);
    }

    protected function createTermiiDriver(): SmsDriver
    {
        return $this->container->make(TermiiSmsDriver::class);
    }
}
