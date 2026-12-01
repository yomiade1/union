<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partner portal: rows are limited to the current partner (ADR-037).
 * Persistent, so Livewire updates from portal pages get the same context;
 * terminate() clears it once the response is sent.
 */
final readonly class ApplyTenantPartnerContext
{
    public function __construct(private PartnerContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        $this->context->partner($tenant);

        /** @var Response */
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->none();
    }
}
