<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Modules\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sits on every module route. A module disabled after its routes were loaded
 * (for example while routes are cached) answers 404 like a missing page.
 */
final readonly class EnsureModuleEnabled
{
    public function __construct(private ModuleRegistry $registry) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->registry->has($module) && $this->registry->isEnabled($module), 404);

        return $next($request);
    }
}
