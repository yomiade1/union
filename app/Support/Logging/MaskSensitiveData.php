<?php

declare(strict_types=1);

namespace App\Support\Logging;

use App\Support\Security\Mask;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Masks secrets, phone numbers and email addresses before a record is written.
 * Values under sensitive keys are hidden; phones and emails in any text are masked.
 */
final class MaskSensitiveData implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: Mask::text($record->message),
            context: $this->mask($record->context),
            extra: $this->mask($record->extra),
        );
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && Mask::isSensitiveKey($key)) {
                $values[$key] = Mask::secret();
            } elseif (is_array($value)) {
                $values[$key] = $this->mask($value);
            } elseif (is_string($value)) {
                $values[$key] = Mask::text($value);
            }
        }

        return $values;
    }
}
