<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Modules\Members\Exceptions\PayslipRefused;
use Modules\Members\Exceptions\ProofRefused;

/**
 * The words a person sees when a proof cannot go ahead (members.verify.*).
 */
final class ProofMessages
{
    public static function refusal(ProofRefused $refused): string
    {
        $key = match ($refused->reason) {
            ProofRefused::TOO_MANY_TRIES => 'too_many_tries',
            ProofRefused::UNION_NOT_OPEN => 'union_not_open',
            ProofRefused::PAYSLIP_OFF => 'payslip_off',
            default => 'other',
        };

        return (string) __('members.verify.refused.'.$key);
    }

    public static function payslip(PayslipRefused $refused): string
    {
        return match ($refused->reason) {
            PayslipRefused::NOT_IMAGE => (string) __('members.verify.payslip_refused.not_image'),
            PayslipRefused::TOO_LARGE => (string) __('members.verify.payslip_refused.too_large', ['mb' => PayslipImage::maxMb()]),
            PayslipRefused::TOO_SMALL => (string) __('members.verify.payslip_refused.too_small'),
            default => (string) __('members.verify.payslip_refused.unreadable'),
        };
    }
}
