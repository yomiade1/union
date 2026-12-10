<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\App;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Partners\Support\PhoneSignIn;

/**
 * Sends a cashier a sign-in code (S5.09, ADR-048). The answer is always the
 * same ("If this phone belongs to a cashier, we sent a code."): a code is sent
 * only when an active row whose role may sign in by phone holds the number,
 * through RequestSignInCode, so every limit, region and pumping rule of M2
 * applies; a refusal is not shown. Codes are shared by phone hash, so a code
 * proves the phone whichever page asked for it.
 */
final readonly class RequestStaffCode
{
    public function __construct(private RequestSignInCode $request) {}

    /**
     * Whether a code was sent (for tests and logs only: never shown).
     */
    public function handle(PhoneNumber $phone, string $ip): bool
    {
        if (! PhoneSignIn::enabled() || PhoneSignIn::rowsFor($phone->hash())->isEmpty()) {
            return false;
        }

        try {
            $this->request->handle($phone, $ip, CodeChannel::Sms, App::getLocale());
        } catch (CodeRequestRefused) {
            return false;
        }

        return true;
    }
}
