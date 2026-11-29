<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Models\User;

/**
 * Turns the app PIN off (MEM-11). Needs the current PIN, unless $force: only
 * right after a code sign-in that followed "Forgot your PIN?". Errors are
 * keyed `current`.
 */
final readonly class RemoveAppPin
{
    public function __construct(private CheckAppPin $check) {}

    /**
     * @throws ValidationException
     * @throws AppPinLocked when the current PIN is locked
     */
    public function handle(User $member, ?string $current, bool $force = false): void
    {
        if (! $force) {
            if ($current === null || $current === '') {
                throw ValidationException::withMessages(['current' => __('identity.pin.errors.current_empty')]);
            }
            if (! $this->check->handle($member, $current)) {
                throw ValidationException::withMessages(['current' => SetAppPin::wrong($this->check->attemptsLeft($member))]);
            }
        }

        $member->forceFill(['app_pin_hash' => null])->save();
        $this->check->clear($member);
    }
}
