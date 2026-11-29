<?php

declare(strict_types=1);

use Filament\Facades\Filament;

function scriptNonces(string $html): array
{
    preg_match_all('/<script\b[^>]*>/i', $html, $tags);

    return array_map(function (string $tag): ?string {
        return preg_match('/\snonce="([^"]+)"/', $tag, $match) === 1 ? $match[1] : null;
    }, $tags[0]);
}

it('serves the sign-in page with the CSP and a nonce on every script', function () {
    $response = $this->get('/admin/login')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $policy, $match);

    expect($policy)->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe-eval')
        ->and(scriptNonces((string) $response->getContent()))->not->toBeEmpty()->each->toBe($match[1]);
});

it('serves panel pages with the CSP and a nonce on every script, with Livewire in CSP-safe mode', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.brand.manage', 'core.audit.view']);

    foreach (['/admin', '/admin/brand', '/admin/settings/core', '/admin/audit-log'] as $path) {
        $response = $this->get($path)->assertOk();
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
        $html = (string) $response->getContent();

        expect(scriptNonces($html))->each->toBe($match[1])
            ->and($html)->toContain('addScopeToNode(document');
    }

    expect(config('livewire.csp_safe'))->toBeTrue()
        ->and(Filament::getPanel('admin')->getAuthMiddleware())->toContain(App\Http\Middleware\AdminIpAllowlist::class);
});

it('draws avatars inline instead of loading them from another site', function () {
    $this->asStaff();

    $this->get('/admin')->assertOk()->assertDontSee('ui-avatars.com')->assertSee('data:image/svg+xml;base64,', false);
});

it('applies the admin IP allowlist to the sign-in page and to Livewire requests', function () {
    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'core.security.admin_ip_allowlist', ['198.51.100.7']);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/admin/login')->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/admin/login')->assertOk();

    expect(Livewire\Livewire::getPersistentMiddleware())->toContain(App\Http\Middleware\AdminIpAllowlist::class);
});
