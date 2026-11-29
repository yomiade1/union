<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

// The offline member card (ADR-034, S3.15): the worker's rules run under Node's test
// runner against the rendered /sw.js; the routes say when to drop the saved copy.

it('passes the service worker rules', function () {
    $path = storage_path('framework/testing/sw-card-'.getmypid().'.js');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, (string) $this->get('/sw.js')->assertOk()->getContent());

    $result = Process::timeout(60)->env(['SW_FILE' => $path])
        ->run(['node', '--test', base_path('tests/js/sw.test.mjs')]);
    File::delete($path);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput());
});

it('asks the worker to drop the card on the welcome and sign-in screens', function (string $path) {
    $this->get($path)->assertHeader('X-Clear-Offline', 'card');
})->with(['/welcome', '/sign-in', '/sign-in/code']);

it('asks the worker to drop the card at sign-out', function () {
    $this->asMember($this->joinedMember('verified')->user()->firstOrFail());

    $this->post('/sign-out')->assertRedirect('/welcome')->assertHeader('X-Clear-Offline', 'card');
});

it('points the card tab at the saved card only for a confirmed member', function (string $status, bool $meta) {
    $this->asMember($this->joinedMember($status)->user()->firstOrFail());

    $response = $this->get('/app/card')->assertOk();
    $tag = '<meta name="offline-card" content="/app/card/offline">';
    $meta ? $response->assertSee($tag, false) : $response->assertDontSee('name="offline-card"', false);
})->with([
    'verified' => ['verified', true],
    'pending' => ['pending', false],
    'rejected' => ['rejected', false],
    'lapsed' => ['lapsed', false],
]);

it('does not point a person with no record at the saved card', function () {
    $this->asMember();

    $this->get('/app/card')->assertOk()->assertDontSee('name="offline-card"', false);
});
