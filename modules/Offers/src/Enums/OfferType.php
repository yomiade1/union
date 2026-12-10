<?php

declare(strict_types=1);

namespace Modules\Offers\Enums;

use Throwable;

/**
 * How a member uses a deal (S5.10, OFR-01, ADR-045).
 */
enum OfferType: string
{
    case InstoreStatic = 'instore_static';
    case InstoreRotating = 'instore_rotating';
    case QrScan = 'qr_scan';
    case OnlineCode = 'online_code';
    case OnlineLink = 'online_link';
    case MemberPrice = 'member_price';
    case Referral = 'referral';

    public function label(): string
    {
        return (string) __('offers.type.'.$this->value);
    }

    /**
     * A cashier checks the member's code at the till (rotating code or its QR).
     */
    public function cashierChecked(): bool
    {
        return in_array($this, [self::InstoreRotating, self::QrScan], true);
    }

    public function online(): bool
    {
        return in_array($this, [self::OnlineCode, self::OnlineLink], true);
    }

    /**
     * Whether a partner may build a deal of this type now: never member_price before in-app sales (M6); referral
     * only while offers.referral.enabled is on (S5.28 adds the setting).
     */
    public function available(): bool
    {
        return match ($this) {
            self::MemberPrice => false,
            self::Referral => self::referralEnabled(),
            default => true,
        };
    }

    private static function referralEnabled(): bool
    {
        try {
            return setting('offers.referral.enabled') === true;
        } catch (Throwable) {
            return false;
        }
    }
}
