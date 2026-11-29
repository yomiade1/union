<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('answers the 6th staff sign-in attempt in a minute with 429', function () {
    Route::middleware(['web', 'throttle:staff-login'])->post('/_test/staff-login', fn () => 'ok');

    foreach (range(1, 5) as $attempt) {
        $this->post('/_test/staff-login', ['email' => 'ada@example.com'])->assertOk();
    }

    $this->post('/_test/staff-login', ['email' => 'ada@example.com'])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertSee("You've tried too many times.", false);

    // Another email from the same address still has its own per-minute allowance.
    $this->post('/_test/staff-login', ['email' => 'bola@example.com'])->assertOk();
});

it('limits CSP reports to 30 a minute from one address', function () {
    foreach (range(1, 30) as $attempt) {
        $this->postJson('/csp-report', ['csp-report' => ['violated-directive' => 'script-src']])->assertNoContent();
    }

    $this->postJson('/csp-report', ['csp-report' => ['violated-directive' => 'script-src']])
        ->assertStatus(429)
        ->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, "You've tried too many times."));
});
