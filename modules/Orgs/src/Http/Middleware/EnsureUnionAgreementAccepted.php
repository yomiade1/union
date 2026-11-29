<?php

declare(strict_types=1);

namespace Modules\Orgs\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Union\Pages\AgreementPage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Union portal: until the current organisation's union has accepted the union
 * agreement, every portal page except AgreementPage redirects there (ORG-02).
 * Sign-out is outside the tenant routes, so it always works. Page loads only
 * (not persistent): the gate is where people land, not a permission check.
 */
final class EnsureUnionAgreementAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        if ($tenant instanceof Organisation && ! $request->routeIs(AgreementPage::getRouteName())) {
            $union = $tenant->union();
            if ($union !== null && $union->agreement_accepted_at === null) {
                return redirect()->to(AgreementPage::getUrl(tenant: $tenant));
            }
        }

        /** @var Response */
        return $next($request);
    }
}
