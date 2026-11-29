<?php

declare(strict_types=1);

namespace Modules\Orgs\Http\Middleware;

use App\Support\Permissions\PlatformPermission;
use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\OrgAccess;
use Modules\Orgs\Support\OrgContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel: staff with orgs.scope.all see every organisation's rows, everyone
 * else sees none (ADR-028). Persistent, so Livewire updates from panel pages
 * get the same context (Livewire runs it before the update, not around it).
 * terminate() clears it once the response is sent.
 */
final readonly class ApplyPlatformOrgContext
{
    public function __construct(private OrgContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && PlatformPermission::check($user, OrgAccess::SCOPE_ALL)) {
            $this->context->none();
        } else {
            $this->context->denied();
        }

        /** @var Response */
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->none();
    }
}
