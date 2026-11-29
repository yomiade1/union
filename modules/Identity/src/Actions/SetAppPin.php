<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AppPinRules;

/**
 * Turns the app PIN on, or changes it (MEM-11). Changing it needs the current
 * PIN. Only an Argon2id hash is stored; the PIN is never logged or audited.
 * Errors are keyed `current`, `pin` and `confirm`.
 */
final readonly class SetAppPin
{
    public function __construct(private CheckAppPin $check, private Hasher $hasher) {}

    /**
     * @throws ValidationException
     * @throws AppPinLocked when the current PIN is locked
     */
    public function handle(User $member, string $pin, string $confirm, ?string $current): void
    {
        $hasPin = $member->getAttribute('app_pin_hash') !== null;
        if ($hasPin && ($current === null || $current === '')) {
            throw ValidationException::withMessages(['current' => __('identity.pin.errors.current_empty')]);
        }

        // The new PIN is checked first, so a typing slip there costs no try of the current PIN.
        $problem = AppPinRules::validate($pin);
        if ($problem !== null) {
            throw ValidationException::withMessages(['pin' => __($problem)]);
        }
        if (! hash_equals($pin, $confirm)) {
            throw ValidationException::withMessages(['confirm' => __('identity.pin.errors.mismatch')]);
        }

        if ($hasPin && ! $this->check->handle($member, (string) $current)) {
            throw ValidationException::withMessages(['current' => self::wrong($this->check->attemptsLeft($member))]);
        }

        $member->forceFill(['app_pin_hash' => $this->hasher->make($pin)])->save();
        $this->check->clear($member);
        RequireAppPin::markUnlocked(session()->driver());
    }

    /** "That PIN is not right. You have :count tries left." */
    public static function wrong(int $left): string
    {
        return trans_choice('identity.unlock.wrong', $left, ['count' => $left]);
    }
}
