<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias offline.clear (ADR-034): tells the service worker to delete the saved member
 * card. On the welcome screen, the sign-in screens and sign-out, so a phone that
 * signs out keeps no card. Safe to run twice.
 */
final class ClearOfflineData
{
    public const string HEADER = 'X-Clear-Offline';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set(self::HEADER, 'card');

        return $response;
    }
}
