<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use Illuminate\Support\Str;

/**
 * Why a sign-in code was not sent (RequestSignInCode), in the order they are checked.
 */
enum CodeRefusal: string
{
    case RegionNotAllowed = 'region_not_allowed';
    case NotMobile = 'not_mobile';
    case ResendTooSoon = 'resend_too_soon';
    case DailyCapPhone = 'daily_cap_phone';
    case IpLimited = 'ip_limited';
    case RangeLimited = 'range_limited';
    case SmsUnavailable = 'sms_unavailable';
    case ChannelUnavailable = 'channel_unavailable';

    public function messageKey(): string
    {
        return 'identity.codes.refused.'.Str::snake($this->name);
    }
}
