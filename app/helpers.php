<?php

declare(strict_types=1);

use App\Support\Money\Money;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRepository;

if (! function_exists('money')) {
    function money(int $kobo, string $currency = 'NGN'): Money
    {
        return new Money($kobo, $currency);
    }
}

if (! function_exists('setting')) {
    /**
     * The resolved value of a registered setting at a scope (the platform when null),
     * or $default when it resolves to null. Unknown keys throw.
     */
    function setting(string $key, ?SettingScope $scope = null, mixed $default = null): mixed
    {
        return app(SettingsRepository::class)->get($key, $scope) ?? $default;
    }
}

if (! function_exists('public_settings')) {
    /**
     * Values of the settings marked public: the only ones that may be sent to the browser.
     *
     * @return array<string, mixed>
     */
    function public_settings(?SettingScope $scope = null): array
    {
        return app(SettingsRepository::class)->publicValues($scope);
    }
}

if (! function_exists('brand')) {
    /**
     * A brand value (name, short_name, code, ...). The only way code reads the brand.
     */
    function brand(string $key = 'name'): mixed
    {
        $value = setting('brand.'.$key);

        // Dark panels use the light logo when no dark one is set.
        return $key === 'logo_dark' ? $value ?? setting('brand.logo') : $value;
    }
}

if (! function_exists('csp_nonce')) {
    /**
     * This request's Content-Security-Policy nonce, for inline script and style tags.
     */
    function csp_nonce(): string
    {
        return app(App\Support\Security\CspNonce::class)->value();
    }
}

if (! function_exists('phone_display')) {
    /**
     * A stored E.164 number for people to read: 0803 412 7756, or the international
     * form for numbers from other countries. Empty for null.
     */
    function phone_display(?string $e164): string
    {
        if ($e164 === null || $e164 === '') {
            return '';
        }

        return PhoneNumber::tryParse($e164)?->display() ?? $e164;
    }
}
