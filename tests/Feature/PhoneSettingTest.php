<?php

declare(strict_types=1);

use App\Support\Settings\InvalidSettingValue;
use Illuminate\Support\Facades\DB;
use Modules\Core\Actions\UpdateSetting;

it('stores brand.support_phone saved as 0803 412 7756 as +2348034127756', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_phone', '0803 412 7756');

    expect(setting('brand.support_phone'))->toBe('+2348034127756')
        ->and(json_decode((string) DB::table('settings')->where('key', 'brand.support_phone')->value('value')))->toBe('+2348034127756');
});

it('rejects +2340000000', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_phone', '+2340000000');
})->throws(InvalidSettingValue::class);
