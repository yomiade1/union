<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\Audit\Audit;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\ConsumeCode;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PhoneSignIn;

/**
 * Signs a cashier in with a text code (S5.09, ADR-048): the same per-address
 * check limit and latest-code rule as members (ConsumeCode), then the account
 * of the active rows whose role may sign in by phone. Logs in on the web
 * guard, starts a new session and marks it as a phone session (the partner
 * row and the phone hash), which RequirePartnerMfa lets through and
 * LimitPhoneSessions keeps to the cashier routes. Audit
 * partners.team.phone_sign_in.
 */
final readonly class SignInStaffByCode
{
    private const int MINUTE = 60;

    public function __construct(
        private RateLimiter $limiter,
        private ConnectionInterface $db,
        private ConsumeCode $consume,
        private Audit $audit,
    ) {}

    /**
     * @throws CodeCheckFailed
     */
    public function handle(PhoneNumber $phone, string $code, Request $request): User
    {
        $checkKey = CheckSignInCode::CHECK_KEY.$request->ip();
        $perMinute = setting('identity.code.checks_per_ip_per_minute');
        if ($this->limiter->tooManyAttempts($checkKey, is_int($perMinute) ? $perMinute : 0)) {
            throw new CodeCheckFailed(CodeFailure::TooManyChecks);
        }
        $this->limiter->hit($checkKey, self::MINUTE);

        $max = setting('identity.code_max_attempts');
        $failure = $this->db->transaction(fn (): ?CodeCheckFailed => $this->consume->handle($phone, $code, is_int($max) ? $max : 0));
        if ($failure !== null) {
            throw $failure;
        }

        $row = PhoneSignIn::enabled() ? PhoneSignIn::rowsFor($phone->hash())->first() : null;
        $user = $row?->user;
        if (! $row instanceof PartnerUser || ! $user instanceof User) {
            throw new CodeCheckFailed(CodeFailure::NoCode);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(PhoneSignIn::SESSION_KEY, $row->id);
        $request->session()->put(PhoneSignIn::HASH_KEY, $phone->hash());

        $this->audit->by($user)->record(PartnersAuditAction::TEAM_PHONE_SIGN_IN, $row->partner, meta: [
            'user' => $user->ulid,
        ]);

        return $user;
    }
}
