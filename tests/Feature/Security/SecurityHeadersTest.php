<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Modules\Core\Actions\UpdateSetting;

function cspDirectives(string $header): array
{
    $directives = [];
    foreach (array_filter(array_map(trim(...), explode(';', $header))) as $directive) {
        $parts = explode(' ', $directive);
        $directives[array_shift($parts)] = $parts;
    }

    return $directives;
}

it('sends every security header on a web page', function () {
    $response = $this->get('/')->assertOk();

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-site')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
        ->assertHeaderMissing('X-Powered-By')
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    $csp = cspDirectives((string) $response->headers->get('Content-Security-Policy'));

    expect($csp['default-src'])->toBe(["'self'"])
        ->and($csp['script-src'][0])->toBe("'self'")
        ->and($csp['script-src'][1])->toStartWith("'nonce-")
        ->and($csp['script-src'][2])->toBe("'strict-dynamic'")
        ->and($csp['style-src'])->toBe(["'self'", "'unsafe-inline'"])
        ->and($csp['img-src'])->toBe(["'self'", 'data:', 'blob:'])
        ->and($csp['font-src'])->toBe(["'self'"])
        ->and($csp['connect-src'])->toBe(["'self'"])
        ->and($csp['frame-ancestors'])->toBe(["'none'"])
        ->and($csp['base-uri'])->toBe(["'self'"])
        ->and($csp['form-action'])->toBe(["'self'"])
        ->and($csp['object-src'])->toBe(["'none'"])
        ->and($csp['report-uri'])->toBe(['/csp-report'])
        ->and($csp)->not->toHaveKey('upgrade-insecure-requests');
});

it('puts the same nonce in the policy and on the Vite script tags', function () {
    // TestCase turns Vite off for page tests (S1.12); this test needs the real one.
    $this->withVite();
    $hot = tempnam(sys_get_temp_dir(), 'hot');
    file_put_contents($hot, 'http://localhost:5173');
    Vite::useHotFile($hot);
    Route::middleware('web')->get('/_test/vite', fn () => Blade::render("@vite('resources/js/app.js')"));

    $response = $this->get('/_test/vite')->assertOk();
    unlink($hot);

    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy);
    preg_match_all('/<script[^>]*nonce="([^"]+)"/', (string) $response->getContent(), $tags);

    expect($policy[1] ?? null)->not->toBeNull()
        ->and(strlen(base64_decode($policy[1], true) ?: ''))->toBe(16)
        ->and($tags[1])->not->toBeEmpty()
        ->and(array_unique($tags[1]))->toBe([$policy[1]]);
});

it('gives each request its own nonce', function () {
    $first = $this->get('/')->headers->get('Content-Security-Policy');
    // A new request starts with fresh scoped instances (as in a new worker request).
    app()->forgetScopedInstances();
    $second = $this->get('/')->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

it('sends the report-only header when the setting is on', function () {
    app(UpdateSetting::class)->handle('system', 'core.security.csp_report_only', true);

    $this->get('/')
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('Content-Security-Policy-Report-Only');
});

it('lets the service worker and manifest load from this origin', function () {
    $csp = cspDirectives((string) $this->get('/')->headers->get('Content-Security-Policy'));

    expect($csp['worker-src'])->toBe(["'self'"])
        ->and($csp['manifest-src'])->toBe(["'self'"]);
});

it('never allows unsafe-eval', function () {
    $response = $this->get('/');

    expect((string) $response->headers->get('Content-Security-Policy'))->not->toContain('unsafe-eval');
});

it('sends HSTS and upgrades requests only in production', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');

    $this->app->detectEnvironment(fn (): string => 'production');

    $response = $this->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    expect(cspDirectives((string) $response->headers->get('Content-Security-Policy')))->toHaveKey('upgrade-insecure-requests');
});

it('lets a route widen the permissions policy', function () {
    Route::middleware(['web', 'permissions-policy:camera=(self)'])->get('/_test/camera', fn () => 'ok');

    $this->get('/_test/camera')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
});
