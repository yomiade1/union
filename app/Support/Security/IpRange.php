<?php

declare(strict_types=1);

namespace App\Support\Security;

use InvalidArgumentException;

/**
 * The network an IP address belongs to, for limits shared by nearby addresses:
 * the /24 of an IPv4 address, the /48 of an IPv6 address.
 */
final class IpRange
{
    public const int IPV4_PREFIX = 24;

    public const int IPV6_PREFIX = 48;

    public static function of(string $ip): string
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);
        if ($packed === false) {
            throw new InvalidArgumentException('Not an IP address.');
        }

        $prefix = strlen($packed) === 4 ? self::IPV4_PREFIX : self::IPV6_PREFIX;
        $bytes = intdiv($prefix, 8);
        $network = substr($packed, 0, $bytes).str_repeat("\0", strlen($packed) - $bytes);

        $text = inet_ntop($network);
        if ($text === false) {
            throw new InvalidArgumentException('Not an IP address.');
        }

        return $text.'/'.$prefix;
    }
}
