<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Mask;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * An application whose email already belongs to an account (M4 close review,
 * SECURITY.md: no account enumeration). Nothing is made; the address gets an
 * email instead, and the applicant sees the same "Check your email and phone"
 * page as a new applicant: the phone code works as usual, an email code never
 * does. Kept in the session under `partners.apply_stand_in`: the masked email,
 * the phone, whether the phone code was entered and when an email "code" was
 * last asked for (for the same resend wait).
 */
final readonly class ApplyStandIn
{
    public const string KEY = 'partners.apply_stand_in';

    public function __construct(private Request $request) {}

    public function start(string $email, PhoneNumber $phone): void
    {
        $this->session()->put(self::KEY, [
            'email' => Mask::email($email),
            'phone' => $phone->e164(),
            'phone_ok' => false,
            'email_sent_at' => now()->getTimestamp(),
        ]);
    }

    public function active(): bool
    {
        return is_array($this->session()->get(self::KEY));
    }

    public function maskedEmail(): string
    {
        return (string) ($this->stored()['email'] ?? '');
    }

    public function phone(): ?PhoneNumber
    {
        $e164 = $this->stored()['phone'] ?? null;

        return is_string($e164) ? PhoneNumber::fromE164($e164) : null;
    }

    public function phoneConfirmed(): bool
    {
        return ($this->stored()['phone_ok'] ?? false) === true;
    }

    public function confirmPhone(): void
    {
        $this->session()->put(self::KEY.'.phone_ok', true);
    }

    /**
     * Seconds left before another email code may be asked for (as SendEmailCode), else 0; starts a new wait when 0.
     */
    public function emailWait(int $resendSeconds): int
    {
        $sentAt = $this->stored()['email_sent_at'] ?? 0;
        $left = (is_int($sentAt) ? $sentAt : 0) + $resendSeconds - now()->getTimestamp();
        if ($left > 0) {
            return $left;
        }
        $this->session()->put(self::KEY.'.email_sent_at', now()->getTimestamp());

        return 0;
    }

    public function forget(): void
    {
        $this->session()->forget(self::KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $stored = $this->session()->get(self::KEY);

        return is_array($stored) ? $stored : [];
    }

    private function session(): Session
    {
        return $this->request->session();
    }
}
