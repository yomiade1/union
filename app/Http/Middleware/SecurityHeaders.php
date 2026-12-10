<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Security\CspNonce;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every web response (docs/SECURITY.md §5): a nonce-based
 * Content-Security-Policy, HSTS in production, and the fixed browser policies.
 * Never add 'unsafe-eval' (ADR-014).
 */
final readonly class SecurityHeaders
{
    /** Request attribute where `permissions-policy:` route middleware leaves its directives. */
    public const string PERMISSIONS_ATTRIBUTE = 'security.permissions_policy';

    private const array PERMISSIONS = ['camera' => '()', 'microphone' => '()', 'geolocation' => '()', 'payment' => '()'];

    public function __construct(
        private Application $app,
        private CspNonce $nonce,
        private Vite $vite,
    ) {}

    /** Request attribute: this page may be framed by pages of the same origin only (frame-ancestors 'self'). */
    public const string FRAME_SELF = 'security.frame_self';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->nonce->value();
        $this->vite->useCspNonce($nonce);

        /** @var Response $response */
        $response = $next($request);

        $production = $this->app->isProduction();
        $reportOnly = setting('core.security.csp_report_only') === true;

        // A page that may be framed by our own pages (the deal preview in the builder, S5.13) says so on the request.
        $frameSelf = $request->attributes->get(self::FRAME_SELF) === true;

        // A response that sets its own policy keeps it: private files carry a stricter sandbox policy (ADR-033).
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set($reportOnly ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy($nonce, $production, $frameSelf));
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', $frameSelf ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-site');
        $response->headers->set('Permissions-Policy', $this->permissions($request));

        if ($production) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function policy(string $nonce, bool $production, bool $frameSelf = false): string
    {
        $img = ["'self'", 'data:', 'blob:'];
        $storage = $this->storageOrigin();
        if ($storage !== null) {
            $img[] = $storage;
        }

        $style = ["'self'", "'unsafe-inline'"];
        $connect = ["'self'"];
        $font = ["'self'"];

        // Local development only: the Vite dev server serves styles and fonts and keeps a websocket open.
        if (! $production && $this->vite->isRunningHot()) {
            $hot = rtrim((string) file_get_contents($this->vite->hotFile()));
            $origin = $this->origin($hot);
            if ($origin !== null) {
                $style[] = $origin;
                $font[] = $origin;
                $img[] = $origin;
                $connect[] = $origin;
                $connect[] = preg_replace('/^http/', 'ws', $origin);
            }
        }

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", "'strict-dynamic'"],
            'style-src' => $style,
            'img-src' => $img,
            'font-src' => $font,
            'connect-src' => $connect,
            // With 'strict-dynamic', script-src 'self' does not cover the service worker: it needs its own directive.
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'frame-ancestors' => [$frameSelf ? "'self'" : "'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'object-src' => ["'none'"],
            'report-uri' => ['/csp-report'],
        ];
        if ($production) {
            $directives['upgrade-insecure-requests'] = [];
        }

        $parts = [];
        foreach ($directives as $name => $sources) {
            $parts[] = trim($name.' '.implode(' ', $sources));
        }

        return implode('; ', $parts);
    }

    private function permissions(Request $request): string
    {
        $features = self::PERMISSIONS;

        $widened = $request->attributes->get(self::PERMISSIONS_ATTRIBUTE, []);
        foreach (is_array($widened) ? $widened : [] as $feature => $allow) {
            if (is_string($feature) && is_string($allow)) {
                $features[$feature] = $allow;
            }
        }

        $parts = [];
        foreach ($features as $feature => $allow) {
            $parts[] = $feature.'='.$allow;
        }

        return implode(', ', $parts);
    }

    /**
     * The public disk's origin when files are served from somewhere other than this app (an S3-compatible bucket).
     */
    private function storageOrigin(): ?string
    {
        $config = $this->app->make('config');
        if ($config->get('filesystems.disks.public.driver') === 'local') {
            return null;
        }

        $url = $config->get('filesystems.disks.public.url');

        return is_string($url) ? $this->origin($url) : null;
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
