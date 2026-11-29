<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Widens the Permissions-Policy for one route: ->middleware('permissions-policy:camera=(self)').
 * SecurityHeaders writes the header.
 */
final class PermissionsPolicy
{
    private const string DIRECTIVE = '/^([a-z-]+)=(\((?:self|"[^"]+"|\s)*\))$/';

    public function handle(Request $request, Closure $next, string ...$directives): Response
    {
        $features = [];
        foreach ($directives as $directive) {
            if (preg_match(self::DIRECTIVE, trim($directive), $match) !== 1) {
                throw new InvalidArgumentException("Permissions-Policy directive [{$directive}] must look like camera=(self).");
            }
            $features[$match[1]] = $match[2];
        }

        $request->attributes->set(SecurityHeaders::PERMISSIONS_ATTRIBUTE, $features);

        return $next($request);
    }
}
