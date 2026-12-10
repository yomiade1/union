<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PhoneSignIn;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a session started with a text code to the cashier routes (S5.09,
 * ADR-048): PhoneSignIn::ROUTES, sign-out, and the portal home, which sends
 * the person to Check a code; anything else is 403, and so is a partner where
 * the phone does not check codes. When the phone sign-in is turned off, the
 * row is removed, or the person's role stops being eligible, the session ends
 * at the next request.
 */
final class LimitPhoneSessions
{
    public const string PREFIX = 'filament.partner.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! PhoneSignIn::isPhoneSession($request)) {
            /** @var Response */
            return $next($request);
        }

        $rows = $this->rows($request);
        if ($rows === []) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('partners.staff_sign_in');
        }

        $tenant = $request->route('tenant');
        $ulid = $tenant instanceof Partner ? $tenant->ulid : (is_string($tenant) ? $tenant : null);
        $ulids = array_map(fn (PartnerUser $row): string => $row->partner->ulid ?? '', $rows);
        abort_if($ulid !== null && ! in_array($ulid, $ulids, true), 403);

        $name = (string) $request->route()?->getName();
        $short = str_starts_with($name, self::PREFIX) ? substr($name, strlen(self::PREFIX)) : $name;
        if (in_array($short, PhoneSignIn::ROUTES, true)) {
            /** @var Response */
            return $next($request);
        }
        if (in_array($short, ['tenant', 'pages.home'], true) && Route::has(PhoneSignIn::LANDING)) {
            return redirect()->route(PhoneSignIn::LANDING, ['tenant' => $ulid ?? $ulids[0]]);
        }

        abort(403);
    }

    /**
     * The person's eligible rows for the phone of this session, or none when the session must end.
     *
     * @return list<PartnerUser>
     */
    private function rows(Request $request): array
    {
        $user = $request->user();
        $hash = $request->session()->get(PhoneSignIn::HASH_KEY);
        if (! $user instanceof User || ! is_string($hash) || ! PhoneSignIn::enabled()) {
            return [];
        }
        $rows = PhoneSignIn::rowsFor($hash)->filter(fn (PartnerUser $row): bool => $row->user_id === $user->id)->values();
        if (! $rows->contains('id', $request->session()->get(PhoneSignIn::SESSION_KEY))) {
            return [];
        }

        return array_values($rows->all());
    }
}
