<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Where a data request stands (S3.20). Received and in progress are open.
 */
enum DataRequestStatus: string
{
    case Received = 'received';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Refused = 'refused';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Received, self::InProgress];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    public function label(): string
    {
        return (string) __('members.data_requests.status.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Received => 'warning',
            self::InProgress => 'info',
            self::Completed => 'success',
            self::Refused => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
