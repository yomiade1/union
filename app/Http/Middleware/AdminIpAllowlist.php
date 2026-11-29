<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * When core.security.admin_ip_allowlist has entries, only those addresses or
 * CIDR ranges reach the admin panel. Others get 403 and an audit entry.
 * The client address comes from TrustProxies (TRUSTED_PROXIES).
 */
final readonly class AdminIpAllowlist
{
    public function __construct(private Audit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $allowed = setting('core.security.admin_ip_allowlist');
        $allowed = is_array($allowed) ? array_values(array_filter($allowed, is_string(...))) : [];

        if ($allowed === []) {
            return $next($request);
        }

        $ip = $request->ip();
        if ($ip !== null && IpUtils::checkIp($ip, $allowed)) {
            return $next($request);
        }

        $this->audit->recordFor(AuditAction::ADMIN_ACCESS_BLOCKED, 'route', $request->route()?->getName(), meta: [
            'path' => '/'.ltrim($request->path(), '/'),
        ]);

        abort(403);
    }
}
