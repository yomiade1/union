<?php

declare(strict_types=1);

namespace Modules\Messaging\Console;

use App\Support\Security\Mask;
use Illuminate\Console\Command;
use Modules\Messaging\Sms\Drivers\FakeSmsDriver;

/**
 * Prints the messages the fake driver kept, so a developer can sign in locally.
 */
final class SmsFakeOutboxCommand extends Command
{
    protected $signature = 'sms:fake-outbox';

    protected $description = 'Show the text messages the test driver kept (local only)';

    public function handle(FakeSmsDriver $fake): int
    {
        if (! $this->laravel->environment('local')) {
            $this->line('Only in local');

            return self::FAILURE;
        }

        $outbox = $fake->outbox();
        if ($outbox === []) {
            $this->line('No messages.');

            return self::SUCCESS;
        }

        // Newest first: time, masked number, text.
        foreach (array_reverse($outbox) as $row) {
            $this->line($row['at'].'  '.Mask::phone($row['to']).'  '.$row['text']);
        }

        return self::SUCCESS;
    }
}
