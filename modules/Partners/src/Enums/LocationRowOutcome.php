<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * What saving an import does with one row (S4.21): adds a new location,
 * updates the location with the same reference, skips it because the
 * location is already listed (here or earlier in the file), or skips it
 * because it has a problem.
 */
enum LocationRowOutcome: string
{
    case New = 'new';
    case Update = 'update';
    case Duplicate = 'duplicate';
    case Problem = 'problem';

    public function label(): string
    {
        return (string) __('partners.locations.import.outcomes.'.$this->value);
    }

    /** The badge colour on the preview. */
    public function colour(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Update => 'info',
            self::Duplicate => 'gray',
            self::Problem => 'danger',
        };
    }

    public function saves(): bool
    {
        return $this === self::New || $this === self::Update;
    }
}
