<?php

declare(strict_types=1);

use App\Support\Security\IpRange;

it('takes the /24 of an IPv4 address', function () {
    expect(IpRange::of('102.89.34.10'))->toBe('102.89.34.0/24')
        ->and(IpRange::of('102.89.34.255'))->toBe('102.89.34.0/24')
        ->and(IpRange::of('102.89.35.1'))->toBe('102.89.35.0/24');
});

it('takes the /48 of an IPv6 address', function () {
    expect(IpRange::of('2001:db8:abcd:12::1'))->toBe('2001:db8:abcd::/48')
        ->and(IpRange::of('2001:0db8:abcd:ffff:ffff:ffff:ffff:ffff'))->toBe('2001:db8:abcd::/48');
});

it('refuses something that is not an IP address', function () {
    IpRange::of('not-an-ip');
})->throws(InvalidArgumentException::class);
