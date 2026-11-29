<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * A mailer is set up, and in production it is one that delivers mail. Warns
 * while the test email from setup was skipped (core.mail.test_skipped).
 */
final readonly class Mail implements HealthCheck
{
    /** Mailers that keep mail on the server instead of sending it. */
    public const array NOT_SENDING = ['log', 'array'];

    public function __construct(private Config $config, private Application $app) {}

    public function name(): string
    {
        return 'mail';
    }

    public function run(): HealthResult
    {
        $mailer = $this->config->get('mail.default');
        if (! is_string($mailer) || ! is_array($this->config->get('mail.mailers.'.$mailer))) {
            return HealthResult::failed('core.health.messages.mail_missing');
        }

        $transport = $this->config->get('mail.mailers.'.$mailer.'.transport');
        if ($this->app->isProduction() && in_array($transport, self::NOT_SENDING, true)) {
            return HealthResult::warning('core.health.messages.mail_not_sending', ['mailer' => $mailer]);
        }

        if (setting('core.mail.test_skipped') === true) {
            return HealthResult::warning('core.health.messages.mail_unconfirmed', ['mailer' => $mailer]);
        }

        return HealthResult::ok('core.health.messages.mail_ok', ['mailer' => $mailer]);
    }
}
