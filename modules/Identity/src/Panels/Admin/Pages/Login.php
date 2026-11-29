<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Pages;

use App\Support\Security\NamedLimiter;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Support\SignInLock;

/**
 * Staff sign-in. Adds the `staff-login` rate limit (per email and address, and
 * per address) and the account lock to the panel's own checks.
 */
final class Login extends BaseLogin
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'identity.signin.form';

    public function getTitle(): string
    {
        return __('identity.signin.title');
    }

    public function getHeading(): string
    {
        return __('identity.signin.heading', ['brand' => brand('name')]);
    }

    public function authenticate(): ?LoginResponse
    {
        if (! $this->isSubmittingMultiFactorChallenge()) {
            $email = $this->data['email'] ?? null;
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            $request = request();
            $wait = app(NamedLimiter::class)->attempt('staff-login', $request->duplicate($request->query->all(), ['email' => $email]));
            if ($wait !== null) {
                throw ValidationException::withMessages([
                    'data.email' => trans_choice('core.errors.too_many_tries', max(1, (int) ceil($wait / 60))),
                ]);
            }

            if (app(SignInLock::class)->isLocked($email)) {
                throw ValidationException::withMessages(['data.email' => __('identity.signin.locked')]);
            }
        }

        return parent::authenticate();
    }
}
