<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Hasher;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;

/**
 * Checks a sign-in code and returns the member it signs in, making the account
 * on first sign-in (MEM-01). Only the latest code for the phone counts. A wrong
 * code adds an attempt, which is saved even though the check then fails: the
 * failure is thrown after the transaction commits. Codes are compared in
 * constant time and never logged.
 */
final readonly class CheckSignInCode
{
    public const string CHECK_KEY = 'identity:code:check:';

    private const int MINUTE = 60;

    public function __construct(
        private RateLimiter $limiter,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @throws CodeCheckFailed
     */
    public function handle(PhoneNumber $phone, string $code, string $ip, string $locale): User
    {
        $checkKey = self::CHECK_KEY.$ip;
        if ($this->limiter->tooManyAttempts($checkKey, self::int('identity.code.checks_per_ip_per_minute'))) {
            throw new CodeCheckFailed(CodeFailure::TooManyChecks);
        }
        $this->limiter->hit($checkKey, self::MINUTE);

        $maxAttempts = self::int('identity.code_max_attempts');

        /** @var User|CodeCheckFailed $outcome */
        $outcome = $this->db->connection()->transaction(function () use ($phone, $code, $locale, $maxAttempts): User|CodeCheckFailed {
            $row = SignInCode::query()->where('phone_hash', $phone->hash())->latest('id')->lockForUpdate()->first();

            if (! $row instanceof SignInCode || $row->used_at !== null) {
                return new CodeCheckFailed(CodeFailure::NoCode);
            }
            if ($row->expires_at->isPast()) {
                return new CodeCheckFailed(CodeFailure::Expired);
            }
            if ($row->attempts >= $maxAttempts) {
                return new CodeCheckFailed(CodeFailure::TooManyAttempts, 0);
            }

            if (! hash_equals($row->code_hash, Hasher::hash($code, SignInCode::HASH_PURPOSE.$row->ulid))) {
                $row->attempts++;
                $row->save();
                $left = max(0, $maxAttempts - $row->attempts);

                return new CodeCheckFailed($left > 0 ? CodeFailure::Wrong : CodeFailure::TooManyAttempts, $left);
            }

            $row->used_at = Carbon::now();
            $row->save();

            return $this->member($phone, $locale);
        });

        if ($outcome instanceof CodeCheckFailed) {
            throw $outcome;
        }

        return $outcome;
    }

    /** The account for the phone, made on first sign-in, or the reason it cannot sign in here. */
    private function member(PhoneNumber $phone, string $locale): User|CodeCheckFailed
    {
        $user = User::withTrashed()->wherePhone($phone)->first();

        if (! $user instanceof User) {
            $user = new User;
            $user->type = UserType::Member;
            $user->status = UserStatus::Active;
            $user->name = null;
            $user->locale = $locale;
            $user->setPhone($phone);
            $user->save();

            return $user;
        }

        return match (true) {
            $user->trashed(), $user->status === UserStatus::Deleted => new CodeCheckFailed(CodeFailure::AccountClosed),
            $user->status === UserStatus::Suspended => new CodeCheckFailed(CodeFailure::AccountSuspended),
            $user->type !== UserType::Member => new CodeCheckFailed(CodeFailure::NotMemberAccount),
            default => $user,
        };
    }

    private static function int(string $key): int
    {
        $value = setting($key);

        return is_int($value) ? $value : 0;
    }
}
