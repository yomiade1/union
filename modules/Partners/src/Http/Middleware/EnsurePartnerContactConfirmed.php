<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\ConfirmContactPhone;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PhoneSignIn;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partner portal: a person whose email is not confirmed, or who manages a
 * partner whose contact phone is not confirmed, is sent to "Check your email
 * and phone" from every portal page, on any device (S4.06, PTR-01). People who
 * cannot change the business details (a cashier) are never held back by the
 * contact phone.
 */
final class EnsurePartnerContactConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = Filament::getTenant();

        // A cashier signed in by phone code (S5.09) may have no email: the phone was just proved.
        if ($user instanceof User && ! PhoneSignIn::isPhoneSession($request) && (
            $user->email_verified_at === null
            || ($tenant instanceof Partner && $tenant->contact_phone_confirmed_at === null
                && PartnerAccess::allows($user, ConfirmContactPhone::BUSINESS_MANAGE, $tenant))
        )) {
            return redirect()->route('partners.confirm');
        }

        /** @var Response */
        return $next($request);
    }
}
