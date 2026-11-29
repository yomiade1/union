<?php

declare(strict_types=1);

use App\Support\Money\Money;

if (! function_exists('money')) {
    function money(int $kobo, string $currency = 'NGN'): Money
    {
        return new Money($kobo, $currency);
    }
}

if (! function_exists('setting')) {
    /**
     * The resolved value of a registered setting. Stub until the settings registry (S1.08): returns $default.
     */
    function setting(string $key, mixed $organisation = null, mixed $default = null): mixed
    {
        return $default;
    }
}

if (! function_exists('brand')) {
    /**
     * A brand value (name, short_name, code, ...). The only way code reads the brand.
     */
    function brand(string $key = 'name'): mixed
    {
        return setting('brand.'.$key);
    }
}
