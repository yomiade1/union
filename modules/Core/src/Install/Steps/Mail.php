<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use Illuminate\Contracts\Config\Repository as Config;
use Modules\Core\Notifications\TestEmail;
use Modules\Identity\Models\User;
use Throwable;

/**
 * Step 5: shows how mail is set up (from the server settings) and sends a test
 * email to the owner. The owner says whether it came, or skips with a warning
 * that stays on the health page. The SMS test arrives in M2.
 */
final readonly class Mail
{
    public function __construct(private Config $config) {}

    /**
     * @return array{mailer: string, host: string|null, from: string|null}
     */
    public function describe(): array
    {
        $mailer = $this->config->get('mail.default');
        $mailer = is_string($mailer) ? $mailer : '';
        $host = $this->config->get('mail.mailers.'.$mailer.'.host');
        $from = $this->config->get('mail.from.address');

        return [
            'mailer' => $mailer,
            'host' => is_string($host) && $host !== '' ? $host : null,
            'from' => is_string($from) && $from !== '' ? $from : null,
        ];
    }

    /** Sends the test email now (not queued). False when the mailer refused it. */
    public function sendTest(User $owner): bool
    {
        try {
            $owner->notifyNow(new TestEmail);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
