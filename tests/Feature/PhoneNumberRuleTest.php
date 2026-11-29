<?php

declare(strict_types=1);

use App\Support\Phone\Rules\PhoneNumberRule;
use Illuminate\Support\Facades\Validator;

function phoneErrors(string $value, PhoneNumberRule $rule = new PhoneNumberRule): array
{
    return Validator::make(['phone' => $value], ['phone' => [$rule]])->errors()->get('phone');
}

it('passes a Nigerian mobile', function () {
    expect(phoneErrors('0803 412 7756'))->toBe([]);
});

it('fails a landline with the mobile message', function () {
    expect(phoneErrors('0201 234 5678'))->toBe([__('core.phone.mobile')])
        ->and(__('core.phone.mobile'))->toBe('Enter a mobile number. We cannot send a code to a landline.');
});

it('fails a UK number with the region message', function () {
    expect(phoneErrors('+447400123456'))->toBe(['Enter a Nigerian mobile number']);
});

it('fails rubbish with the format message', function () {
    expect(phoneErrors('abc'))->toBe(['Enter a phone number like 0803 412 7756'])
        ->and(phoneErrors('0803'))->toBe(['Enter a phone number like 0803 412 7756']);
});

it('accepts any region and landlines when told to', function () {
    $any = new PhoneNumberRule(regions: [], mobileOnly: false);

    expect(phoneErrors('+447400123456', $any))->toBe([])
        ->and(phoneErrors('0201 234 5678', $any))->toBe([])
        ->and(phoneErrors('abc', $any))->toBe(['Enter a phone number like 0803 412 7756']);
});
