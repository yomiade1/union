<?php

declare(strict_types=1);

use App\Support\View\IconSprite;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    // A build manifest of our own, so the test does not depend on a real build.
    $this->manifestPath = public_path('build/manifest.json');
    $this->original = File::exists($this->manifestPath) ? File::get($this->manifestPath) : null;
    File::ensureDirectoryExists(dirname($this->manifestPath));
    File::put($this->manifestPath, json_encode([
        'resources/css/app.css' => ['file' => 'assets/app-abc123.css', 'isEntry' => true],
        'resources/js/app.js' => ['file' => 'assets/app-def456.js', 'isEntry' => true],
    ]));
});

afterEach(function () {
    $this->original === null ? File::delete($this->manifestPath) : File::put($this->manifestPath, $this->original);
});

it('serves the worker with its headers', function () {
    $response = $this->get('/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/');

    expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($response->headers->get('Cache-Control'))->toContain('no-cache');
});

it('changes its version with the build manifest', function () {
    $first = (string) $this->get('/sw.js')->getContent();
    expect($first)->toContain(sha1((string) File::get($this->manifestPath)))->not->toContain('__VERSION__');

    File::put($this->manifestPath, json_encode(['resources/js/app.js' => ['file' => 'assets/app-999.js']]));

    expect((string) $this->get('/sw.js')->getContent())->not->toBe($first)
        ->toContain(sha1((string) File::get($this->manifestPath)));
});

it('precaches the offline page and the built files', function () {
    $js = (string) $this->get('/sw.js')->getContent();

    expect($js)->not->toContain('__PRECACHE__')
        ->toContain('"\/offline"')
        ->toContain('build\/assets\/app-abc123.css')
        ->toContain('build\/assets\/app-def456.js')
        ->toContain(str_replace('/', '\/', parse_url(IconSprite::url(), PHP_URL_PATH)))
        ->toContain('"\/app-icon.svg"');
});

it('is valid JavaScript', function () {
    $path = storage_path('framework/testing/sw-'.getmypid().'.js');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, (string) $this->get('/sw.js')->getContent());

    $result = Process::run(['node', '--check', $path]);
    File::delete($path);

    expect($result->successful())->toBeTrue($result->errorOutput());
});

it('shows the offline page', function () {
    $this->get('/offline')->assertOk()
        ->assertSee("You're offline")
        ->assertSee('Check your data or Wi-Fi, then try again.');
});
