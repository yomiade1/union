<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * A referral (S3.19): joined through the link, confirmed by the union, rewarded
 * once M6 posts the reward, or void (recorded, never rewarded).
 */
enum ReferralStatus: string
{
    case Joined = 'joined';
    case Confirmed = 'confirmed';
    case Rewarded = 'rewarded';
    case Void = 'void';
}
