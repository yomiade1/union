<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Why a referral will never be rewarded (THREAT-MODEL T15): both people used the
 * same browser, the referrer passed the monthly cap, the referrer stopped being
 * confirmed, or an account was deleted (S3.21).
 */
enum ReferralVoid: string
{
    case SameDevice = 'same_device';
    case Cap = 'cap';
    case ReferrerEnded = 'referrer_ended';
    case AccountDeleted = 'account_deleted';
}
