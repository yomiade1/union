<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Mail from the platform's own address goes out with the brand name as the
 * sender name, read at send time (CONFIGURATION.md §4), so a long-running
 * worker picks up a renamed brand on its next message.
 */
final readonly class UseBrandAsMailSender
{
    public function __construct(private Config $config) {}

    public function handle(MessageSending $event): void
    {
        $address = $this->config->get('mail.from.address');
        if (! is_string($address) || $address === '') {
            return;
        }

        $from = [];
        foreach ($event->message->getFrom() as $sender) {
            $from[] = strcasecmp($sender->getAddress(), $address) === 0
                ? new Address($sender->getAddress(), brand('name'))
                : $sender;
        }

        if ($from !== []) {
            $event->message->from(...$from);
        }
    }
}
