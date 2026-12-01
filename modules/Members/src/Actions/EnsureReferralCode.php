<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Members\Models\Member;
use RuntimeException;

/**
 * The member's invite code (S3.19): 8 Crockford base32 characters from random_int,
 * set once and kept. Nothing about the person is in it (no personal data in URLs).
 */
final class EnsureReferralCode
{
    public const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const int LENGTH = 8;

    /** The route pattern and the cookie check. */
    public const string PATTERN = '/^[0-9A-HJKMNP-TV-Z]{8}$/';

    private const int TRIES = 5;

    public function handle(Member $member): string
    {
        if ($member->referral_code !== null) {
            return $member->referral_code;
        }

        for ($try = 0; $try < self::TRIES; $try++) {
            $code = self::random();
            try {
                // Only fills an empty code, so two requests at once keep the first.
                $set = Member::query()->withoutGlobalScopes()->whereKey($member->id)->whereNull('referral_code')
                    ->update(['referral_code' => $code]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $stored = Member::query()->withoutGlobalScopes()->whereKey($member->id)->value('referral_code');
            if (is_string($stored)) {
                $member->referral_code = $stored;
                $member->syncOriginalAttribute('referral_code');

                return $stored;
            }
            if ($set === 0) {
                break;
            }
        }

        throw new RuntimeException('Could not make a referral code.');
    }

    public static function random(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
