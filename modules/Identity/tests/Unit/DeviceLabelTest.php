<?php

declare(strict_types=1);

use Modules\Identity\Enums\DeviceKind;
use Modules\Identity\Support\DeviceLabel;

it('reads the kind and model from a User-Agent header', function (string $ua, DeviceKind $kind, ?string $label) {
    expect(DeviceLabel::parse($ua))->toBe(['kind' => $kind, 'label' => $label]);
})->with([
    'Tecno' => ['Mozilla/5.0 (Linux; Android 13; TECNO KI5k Build/TP1A.220624.014; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/120.0 Mobile Safari/537.36', DeviceKind::Android, 'TECNO KI5k'],
    'Samsung' => ['Mozilla/5.0 (Linux; Android 14; SM-A055F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36', DeviceKind::Android, 'SM-A055F'],
    'Android, model hidden' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36', DeviceKind::Android, null],
    'iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', DeviceKind::Iphone, null],
    'iPad' => ['Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', DeviceKind::Ipad, null],
    'Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', DeviceKind::Windows, null],
    'Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', DeviceKind::Mac, null],
    'Linux' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', DeviceKind::Linux, null],
    'unknown' => ['curl/8.5.0', DeviceKind::Other, null],
    'empty' => ['', DeviceKind::Other, null],
]);

it('names each kind for people', function () {
    expect(DeviceKind::Android->label())->toBe('Android phone')
        ->and(DeviceKind::Other->label())->toBe('Phone or computer');
});
