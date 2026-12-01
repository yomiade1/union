<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * The details a location import file can hold (S4.21), in the order the map
 * page lists them. Name, address and state are needed.
 */
enum LocationField: string
{
    case Name = 'name';
    case Address = 'address';
    case State = 'state';
    case Lga = 'lga';
    case Brand = 'brand';
    case Phone = 'phone';
    case Latitude = 'latitude';
    case Longitude = 'longitude';
    case Hours = 'hours';
    case Reference = 'reference';

    public function required(): bool
    {
        return in_array($this, [self::Name, self::Address, self::State], true);
    }

    public function label(): string
    {
        return (string) __('partners.locations.import.fields.'.$this->value);
    }
}
