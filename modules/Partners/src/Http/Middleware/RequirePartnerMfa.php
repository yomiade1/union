<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;

/**
 * Partner portal pages: a person without an authenticator app is sent to set
 * one up while partners.portal.mfa_required is on (ADR-038). Read on every
 * request, so changing the setting needs no restart or route cache rebuild.
 */
final class RequirePartnerMfa extends EnsureMultiFactorAuthenticationIsEnabled
{
    public const string SETTING = 'partners.portal.mfa_required';

    public function handle(Request $request, Closure $next): mixed
    {
        if (! (bool) setting(self::SETTING)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
