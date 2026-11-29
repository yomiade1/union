<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Laravel\Horizon\Horizon;

it('lets staff with core.health.view open the dashboard', function () {
    $this->actingAs($this->staff(['core.health.view']));

    $response = $this->get('/admin/horizon')->assertOk();
    $nonce = $response->headers->get('Content-Security-Policy');
    expect($response->getContent())->toContain('nonce="')
        ->and($nonce)->toContain("'nonce-");
});

it('refuses staff without core.health.view', function () {
    $this->actingAs($this->staff(['core.settings.view']));

    $this->get('/admin/horizon')->assertForbidden();
});

it('refuses guests, also in the local environment', function () {
    app()->instance('env', 'local');

    $this->get('/admin/horizon')->assertForbidden();
    expect(Horizon::check(request()))->toBeFalse();
});

it('schedules the heartbeats, the digest and Horizon upkeep', function () {
    $events = collect(app(Schedule::class)->events());
    $describe = $events->map(fn ($event): string => ($event->description ?? $event->command ?? '').' '.$event->expression.' '.($event->timezone ?? ''));

    expect($describe->filter(fn (string $d): bool => str_contains($d, 'QueueHeartbeat@'))->count())->toBe(4)
        ->and($describe->contains(fn (string $d): bool => str_contains($d, 'SchedulerHeartbeat') && str_contains($d, '* * * * *')))->toBeTrue()
        ->and($describe->contains(fn (string $d): bool => str_contains($d, 'SendErrorDigest') && str_contains($d, '0 7 * * * Africa/Lagos')))->toBeTrue()
        ->and($describe->contains(fn (string $d): bool => str_contains($d, 'horizon:snapshot') && str_contains($d, '*/5 * * * *')))->toBeTrue()
        ->and($describe->contains(fn (string $d): bool => str_contains($d, 'queue:prune-failed --hours=720')))->toBeTrue();
});
