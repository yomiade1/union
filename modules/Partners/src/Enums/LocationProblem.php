<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Why a row of a location import cannot be saved (S4.21).
 */
enum LocationProblem: string
{
    case MissingName = 'missing_name';
    case MissingAddress = 'missing_address';
    case BadState = 'bad_state';
    case UnknownBrand = 'unknown_brand';
    case BadPhone = 'bad_phone';
    case BadCoordinates = 'bad_coordinates';
    case BadHours = 'bad_hours';
    case TooLong = 'too_long';

    public function label(): string
    {
        return (string) __('partners.locations.import.problems.'.$this->value);
    }
}
