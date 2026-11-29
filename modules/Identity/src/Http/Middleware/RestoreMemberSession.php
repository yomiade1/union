<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Actions\ResumeTrustedDevice;
use Modules\Identity\Support\DeviceCookies;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member app routes (alias `member.restore`): gives the browser a device cookie
 * when it has none, and signs a guest back in on a trusted device.
 */
final readonly class RestoreMemberSession
{
    public function __construct(private ResumeTrustedDevice $resume) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            $this->resume->handle($request);
        }

        DeviceCookies::device($request);

        return $next($request);
    }
}
