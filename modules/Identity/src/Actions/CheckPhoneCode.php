<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\ConsumeCode;

/**
 * Checks a code texted to a phone that is not being signed in with, such as a
 * partner's contact phone (S4.06, ADR-038). The code was sent by
 * RequestSignInCode, so every sign-in limit applies; the per-IP check limit is
 * the sign-in one. Never makes or signs in a user.
 */
final readonly class CheckPhoneCode
{
    private const int MINUTE = 60;

    public function __construct(
        private RateLimiter $limiter,
        private ConnectionResolverInterface $db,
        private ConsumeCode $consume,
    ) {}

    /**
     * @throws CodeCheckFailed
     */
    public function handle(PhoneNumber $phone, string $code, string $ip): void
    {
        $checkKey = CheckSignInCode::CHECK_KEY.$ip;
        $perMinute = setting('identity.code.checks_per_ip_per_minute');
        if ($this->limiter->tooManyAttempts($checkKey, is_int($perMinute) ? $perMinute : 0)) {
            throw new CodeCheckFailed(CodeFailure::TooManyChecks);
        }
        $this->limiter->hit($checkKey, self::MINUTE);

        $maxAttempts = setting('identity.code_max_attempts');

        $failure = $this->db->connection()->transaction(
            fn (): ?CodeCheckFailed => $this->consume->handle($phone, $code, is_int($maxAttempts) ? $maxAttempts : 0),
        );

        if ($failure instanceof CodeCheckFailed) {
            throw $failure;
        }
    }
}
