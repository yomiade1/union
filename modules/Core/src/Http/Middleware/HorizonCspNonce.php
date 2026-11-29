<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Horizon\Horizon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives Horizon's inline styles and script this request's CSP nonce.
 */
final class HorizonCspNonce
{
    public function handle(Request $request, Closure $next): Response
    {
        Horizon::cspNonce(csp_nonce());

        return $next($request);
    }
}
