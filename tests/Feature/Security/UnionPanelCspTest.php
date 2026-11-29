<?php

declare(strict_types=1);

/**
 * @return list<string|null> the nonce of every script tag, null where it has none
 */
function unionScriptNonces(string $html): array
{
    preg_match_all('/<script\b[^>]*>/i', $html, $tags);

    return array_map(fn (string $tag): ?string => preg_match('/\snonce="([^"]+)"/', $tag, $match) === 1 ? $match[1] : null, $tags[0]);
}

it('serves the union sign-in page with the CSP and a nonce on every script', function () {
    $response = $this->get('/union/login')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $policy, $match);

    expect($policy)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe-eval')
        ->and(unionScriptNonces((string) $response->getContent()))->not->toBeEmpty()->each->toBe($match[1]);
});

it('serves the union dashboard with the CSP, the nonce\'d scope script and no unsafe-eval', function () {
    $tree = $this->organisationTree();
    $this->asUnionAdmin($tree['union']);

    $response = $this->get('/union/'.$tree['union']->ulid)->assertOk();
    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $policy, $match);
    $html = (string) $response->getContent();

    expect($policy)->not->toContain('unsafe-eval')
        ->and(unionScriptNonces($html))->not->toBeEmpty()->each->toBe($match[1])
        ->and($html)->toContain('addScopeToNode(document')
        ->and(config('livewire.csp_safe'))->toBeTrue();
});

it('uses the admin security middleware without the admin IP allowlist', function () {
    $middleware = Filament\Facades\Filament::getPanel('union')->getMiddleware();

    expect($middleware)->toContain(App\Http\Middleware\SecurityHeaders::class, 'throttle:web', Modules\Core\Http\Middleware\EnsureInstalled::class)
        ->not->toContain(App\Http\Middleware\AdminIpAllowlist::class);
});
