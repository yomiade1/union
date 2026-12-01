<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Why a person was not confirmed. Automatic rejections always use NoMatch
 * (ADR-031); a union admin chooses any of them (S3.12), shown as chosen (S3.11).
 */
enum RejectReason: string
{
    case NoMatch = 'no_match';
    case NotOnList = 'not_on_list';
    case DetailsMismatch = 'details_mismatch';
    case PayslipUnclear = 'payslip_unclear';
    case NotMember = 'not_member';
    case RecheckExpired = 'recheck_expired';
}
