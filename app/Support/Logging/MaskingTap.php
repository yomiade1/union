<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * Channel tap: adds MaskSensitiveData to a log channel. Set on every channel in config/logging.php.
 */
final class MaskingTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new MaskSensitiveData);
        }
    }
}
