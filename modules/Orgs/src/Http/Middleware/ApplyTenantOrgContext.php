<?php

declare(strict_types=1);

namespace Modules\Orgs\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Union portal: rows are limited to the current organisation's tree, and
 * permission checks use roles held at that organisation (ADR-028). Persistent,
 * so Livewire updates from portal pages get the same context; terminate()
 * clears it once the response is sent.
 */
final readonly class ApplyTenantOrgContext
{
    public function __construct(private OrgContext $context, private PermissionRegistrar $permissions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Organisation, 404);

        $this->context->tree($tenant);
        $this->permissions->setPermissionsTeamId($tenant->id);

        $user = $request->user();
        if ($user instanceof User) {
            // Spatie caches roles for the team they were loaded with.
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        /** @var Response */
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->none();
        $this->permissions->setPermissionsTeamId(null);
    }
}
