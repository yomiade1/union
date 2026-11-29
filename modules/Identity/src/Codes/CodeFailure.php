<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use Illuminate\Support\Str;

/**
 * Why a sign-in code check did not sign the person in (CheckSignInCode).
 */
enum CodeFailure: string
{
    case NoCode = 'no_code';
    case Expired = 'expired';
    case Wrong = 'wrong';
    case TooManyAttempts = 'too_many_attempts';
    case TooManyChecks = 'too_many_checks';
    case AccountSuspended = 'account_suspended';
    case AccountClosed = 'account_closed';
    case NotMemberAccount = 'not_member_account';

    public function messageKey(): string
    {
        return 'identity.codes.failed.'.Str::snake($this->name);
    }
}
