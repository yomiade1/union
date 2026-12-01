<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Kinds of CAC registration: company (RC), business name (BN) and incorporated trustees (IT).
 */
enum CacType: string
{
    case Rc = 'rc';
    case Bn = 'bn';
    case It = 'it';

    /**
     * The prefix the number is written with: RC, BN or IT.
     */
    public function prefix(): string
    {
        return strtoupper($this->value);
    }

    public function label(): string
    {
        return (string) __('partners.cac_type.'.$this->value);
    }
}
