<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;

/**
 * The words a member sees when a code is not sent or not accepted
 * (identity.codes.refused.* and identity.codes.failed.*, ui-copy.md §6).
 */
final class SignInMessages
{
    private const int MINUTE = 60;

    public static function refusal(CodeRequestRefused $refused): string
    {
        $key = $refused->reason->messageKey();

        return match ($refused->reason) {
            CodeRefusal::ResendTooSoon => trans_choice($key, max(1, $refused->retryAfter ?? 1)),
            CodeRefusal::IpLimited => trans_choice($key, self::minutes($refused->retryAfter)),
            default => (string) __($key),
        };
    }

    public static function failure(CodeCheckFailed $failed): string
    {
        $key = $failed->reason->messageKey();

        return $failed->reason === CodeFailure::TooManyChecks
            ? trans_choice($key, 1)
            : (string) __($key);
    }

    /** Whole minutes, rounded up, at least one. */
    private static function minutes(?int $seconds): int
    {
        return max(1, (int) ceil(($seconds ?? self::MINUTE) / self::MINUTE));
    }
}
